<?php
defined( 'ABSPATH' ) || exit;

/**
 * 編集画面の「かかしAI」パネルと公開前チェック。
 * メタボックスなので、ブロックエディタと旧エディタの両方で動く。
 * 記事の書き換えはしない（読むだけ）。
 */
class Kakashiai_Editor {
	const MAX_CONTENT = 500000;

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function post_types() {
		return array_diff( array_values( get_post_types( array( 'public' => true, 'show_ui' => true ) ) ), array( 'attachment' ) );
	}

	public static function add_box( $post_type ) {
		if ( kakashiai_can_use() && Kakashiai_API::is_connected() && in_array( $post_type, self::post_types(), true ) ) {
			add_meta_box( 'kakashiai', 'かかしAI', array( __CLASS__, 'render' ), $post_type, 'side', 'high' );
		}
	}

	public static function render( $post ) {
		wp_enqueue_script( 'kakashiai-highlight', plugins_url( 'assets/highlight.js', KAKASHIAI_FILE ), array( 'wp-data' ), KAKASHIAI_VERSION, true );
		wp_enqueue_script( 'kakashiai-editor', plugins_url( 'assets/editor.js', KAKASHIAI_FILE ), array( 'wp-api-fetch', 'kakashiai-highlight' ), KAKASHIAI_VERSION, true );
		$status = Kakashiai_API::status();
		$left   = is_wp_error( $status ) ? null : (int) $status['draft_checks_left'];

		echo '<div id="kakashiai-draft" data-post="' . (int) $post->ID . '">';
		echo '<p><button type="button" class="button" id="kakashiai-check"' . disabled( 0 === $left, true, false ) . '>公開前チェックをする</button><span class="spinner" id="kakashiai-spinner"></span></p>';
		echo '<p id="kakashiai-left">' . ( null === $left ? '' : '残り ' . (int) $left . '回' ) . '</p>';
		echo '<div id="kakashiai-result" role="status" aria-live="polite"></div>';
		echo '<p class="description">チェックすると、いま書いているタイトルと本文がかかしAIに送られ、外部のAIサービスが判定します。画像の中の文字は対象外です。個人情報は入れないでください。</p>';
		echo '</div>';

		if ( 'publish' !== $post->post_status ) {
			return;
		}
		$hits = Kakashiai_Violations::for_post( $post->ID );
		echo '<hr><p><strong>公開中のページへの指摘</strong></p>';
		if ( is_wp_error( $hits ) ) {
			echo '<p>' . esc_html( $hits->get_error_message() ) . '</p>';
			return;
		}
		if ( ! $hits && Kakashiai_Violations::may_miss() ) {
			echo '<p>このページに結びつく指摘は見つかりませんでした。公開サイトと WordPress のドメインが違うため、照合できていない場合があります。<a href="' . esc_url( admin_url( 'admin.php?page=kakashiai' ) ) . '">指摘の一覧</a>でも確認してください。</p>';
			return;
		}
		if ( ! $hits ) {
			echo '<p>前回までの巡回では、このページへの指摘はありません（まだ巡回していない場合もあります）。</p>';
			return;
		}
		echo '<p class="description" id="kakashiai-published">直した指摘も、このページを次に巡回するまで一覧に残ります。</p>';
		$suggest = ! is_wp_error( $status ) && ! empty( $status['plan']['suggestions'] );
		foreach ( $hits as $v ) {
			// 画像の中の文字は本文にないので、場所を探さない（data-severity のある指摘だけを探す）。
			echo '<details class="kakashiai-item"';
			if ( 'image' !== $v['source'] ) {
				echo ' data-severity="' . esc_attr( $v['severity'] ) . '"';
			}
			echo '><summary>' . wp_kses_post( Kakashiai_Violations::badge( $v['severity'] ) ) . ' ' . esc_html( $v['rule_name'] ) . '</summary>';
			Kakashiai_Violations::render_body( $v, $suggest );
			echo '</details>';
		}
	}

	public static function routes() {
		register_rest_route(
			'kakashiai/v1',
			'/draft-check',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'draft_check' ),
				'permission_callback' => function ( WP_REST_Request $req ) {
					return kakashiai_can_use() && current_user_can( 'edit_post', (int) $req['post_id'] );
				},
				'args'                => array(
					'post_id' => array( 'type' => 'integer', 'required' => true ),
					'title'   => array( 'type' => 'string', 'default' => '' ),
					'content' => array( 'type' => 'string', 'default' => '' ),
				),
			)
		);
	}

	/** 本文の HTML を、判定に送る文章だけにする。 */
	public static function to_text( $title, $content ) {
		$html = strip_shortcodes( $content );
		$html = preg_replace( '#<!--.*?-->#s', '', $html );
		$html = preg_replace( '#<(br|/p|/h[1-6]|/li|/td|/th|/div|/figcaption)\b[^>]*>#i', "$0\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $title . "\n" . $html ), ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( "/\n{3,}/", "\n\n", $text ) );
	}

	public static function draft_check( WP_REST_Request $req ) {
		if ( strlen( $req['content'] ) > self::MAX_CONTENT ) {
			return new WP_Error( 'kakashiai_too_large', '本文が長すぎます。', array( 'status' => 413 ) );
		}
		$text = self::to_text( $req['title'], $req['content'] );
		if ( '' === $text ) {
			return new WP_Error( 'kakashiai_empty', 'チェックする文章がありません。', array( 'status' => 400 ) );
		}
		// サーバーは先頭の5,000字だけを判定する。続きがあることを伝えるため少し多めに送る。
		$text = mb_substr( $text, 0, 20000 );
		$res = Kakashiai_API::request( 'POST', 'draft-check', array( 'text' => $text ), 120 );
		delete_transient( 'kakashiai_status' ); // 残り回数を読み直す。
		if ( is_wp_error( $res ) ) {
			$data = $res->get_error_data();
			$code = is_array( $data ) && ! empty( $data['status'] ) ? (int) $data['status'] : 502;
			// 接続キーの不正（401）をそのまま返すと、WordPress のログイン切れに見えてしまう。
			$res->add_data( array( 'status' => $code >= 400 && 401 !== $code ? $code : 502 ) );
			return $res;
		}
		return array(
			'violations' => Kakashiai_Violations::items( $res ),
			'truncated'  => ! empty( $res['truncated'] ),
			'left'       => isset( $res['draft_checks_left'] ) ? (int) $res['draft_checks_left'] : 0,
			'disclaimer' => isset( $res['disclaimer'] ) && is_string( $res['disclaimer'] ) ? $res['disclaimer'] : '',
		);
	}
}
