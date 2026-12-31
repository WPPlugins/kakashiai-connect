<?php
defined( 'ABSPATH' ) || exit;

/** かかしAI から届いた指摘を、記事やページと結びつける。 */
class Kakashiai_Violations {
	const SEVERITY = array( 'high' => '高', 'medium' => '中', 'low' => '参考' );

	/** URL の違い（http/https、www、末尾の /、エンコード）を吸収した比較用のパス。 */
	public static function path_key( $url ) {
		$parts = wp_parse_url( (string) $url );
		if ( ! is_array( $parts ) ) {
			return null;
		}
		$path = isset( $parts['path'] ) ? rawurldecode( $parts['path'] ) : '';
		$key  = '/' . trim( $path, '/' );
		// 「?p=123」のような URL のサイトでは、クエリがないと記事を区別できない。
		return empty( $parts['query'] ) ? $key : $key . '?' . $parts['query'];
	}

	/** www の有無をそろえた比較用のドメイン。 */
	public static function host( $url ) {
		return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) ) );
	}

	/** 公開サイトと WordPress のドメインが違うか（ヘッドレス構成など）。 */
	public static function is_other_host( $url ) {
		return self::host( $url ) !== self::host( home_url() );
	}

	/** 巡回したページの URL から記事を探す。見つからない、または1つに決まらなければ 0。 */
	public static function find_post( $url ) {
		static $found = array();
		if ( isset( $found[ $url ] ) ) {
			return $found[ $url ];
		}
		if ( ! self::is_other_host( $url ) ) {
			$found[ $url ] = url_to_postid( $url );
			return $found[ $url ];
		}
		// ドメインが違うサイトでは記事の前のパスも違うことが多いので、URL の最後の記事名で探す。
		$path  = trim( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), '/' );
		$parts = explode( '/', $path );
		$name  = end( $parts );
		$ids   = '' === $name ? array() : get_posts(
			array(
				'name'        => $name,
				'post_type'   => array_values( Kakashiai_Editor::post_types() ),
				'post_status' => 'publish',
				'numberposts' => 2,
				'fields'      => 'ids',
			)
		);
		// 同じ記事名が2つ以上あるときは、別の記事に結びつけないよう諦める。
		$found[ $url ] = 1 === count( $ids ) ? (int) $ids[0] : 0;
		return $found[ $url ];
	}

	/** 照合に失敗した可能性があるか。true なら「指摘はありません」と言い切らない。 */
	public static function may_miss() {
		$all = Kakashiai_API::violations();
		if ( is_wp_error( $all ) ) {
			return false;
		}
		foreach ( self::items( $all ) as $v ) {
			if ( self::is_other_host( $v['page_url'] ) ) {
				return true;
			}
		}
		return false;
	}

	/** @return array|WP_Error 記事の指摘だけを重い順に返す。 */
	public static function for_post( $post_id ) {
		$all = Kakashiai_API::violations();
		if ( is_wp_error( $all ) ) {
			return $all;
		}
		$key  = self::path_key( get_permalink( $post_id ) );
		$hits = array();
		foreach ( self::items( $all ) as $v ) {
			$same_path = null !== $key && self::path_key( $v['page_url'] ) === $key;
			if ( $same_path || ( self::is_other_host( $v['page_url'] ) && self::find_post( $v['page_url'] ) === (int) $post_id ) ) {
				$hits[] = $v;
			}
		}
		return self::sort( $hits );
	}

	/** 同じ文の指摘を1件にまとめる（記事タイトルが一覧や前後の記事に再表示される分）。 */
	public static function grouped( $data ) {
		$groups = array();
		foreach ( self::sort( self::items( $data ) ) as $v ) {
			$key = md5( preg_replace( '/\s+/u', '', $v['detected_text'] ) );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = $v + array( 'pages' => array() );
			}
			$groups[ $key ]['pages'][ $v['page_url'] ] = true;
		}
		foreach ( $groups as &$g ) {
			$g['pages'] = array_keys( $g['pages'] );
		}
		return array_values( $groups );
	}

	/** 外から届いたデータなので、形をそろえてから使う。 */
	public static function items( $data ) {
		$out = array();
		foreach ( isset( $data['violations'] ) && is_array( $data['violations'] ) ? $data['violations'] : array() as $v ) {
			if ( ! is_array( $v ) ) {
				continue;
			}
			$row = array();
			foreach ( array( 'page_url', 'rule_name', 'detected_text', 'reason', 'severity', 'suggestion', 'source' ) as $f ) {
				$row[ $f ] = isset( $v[ $f ] ) && is_string( $v[ $f ] ) ? $v[ $f ] : '';
			}
			if ( ! isset( self::SEVERITY[ $row['severity'] ] ) ) {
				$row['severity'] = 'low';
			}
			$out[] = $row;
		}
		return $out;
	}

	/** 重い順。PHP 7.4 の usort は同順位の並びを保たないので、重さごとに集めてつなぐ。 */
	private static function sort( $items ) {
		$by = array_fill_keys( array_keys( self::SEVERITY ), array() );
		foreach ( $items as $v ) {
			$by[ $v['severity'] ][] = $v;
		}
		return array_merge( ...array_values( $by ) );
	}

	public static function badge( $severity ) {
		return '<span class="kakashiai-badge kakashiai-' . esc_attr( $severity ) . '">' . esc_html( self::SEVERITY[ $severity ] ) . '</span>';
	}

	/** 指摘1件の中身。すべて外から届く文字なので、必ずエスケープする。 */
	public static function render_body( $v, $can_suggest ) {
		echo '<p class="kakashiai-quote">' . esc_html( $v['detected_text'] ) . '</p>';
		if ( 'image' === $v['source'] ) {
			echo '<p class="description">画像の中の文字です。</p>';
		}
		if ( '' !== $v['reason'] ) {
			echo '<p>' . esc_html( $v['reason'] ) . '</p>';
		}
		if ( $can_suggest && '' !== $v['suggestion'] ) {
			echo '<p><strong>修正例</strong><br>' . esc_html( $v['suggestion'] ) . '</p>';
		}
	}
}
