<?php
defined( 'ABSPATH' ) || exit;

/** 管理画面: 指摘一覧、設定、ダッシュボードの小窓、投稿一覧の列。 */
class Kakashiai_Admin {
	const PER_PAGE = 10;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'columns' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'widget' ) );
		foreach ( array( 'connect', 'disconnect', 'verify', 'refresh' ) as $a ) {
			add_action( 'admin_post_kakashiai_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	public static function assets() {
		if ( kakashiai_can_use() ) {
			wp_enqueue_style( 'kakashiai-admin', plugins_url( 'assets/admin.css', KAKASHIAI_FILE ), array(), KAKASHIAI_VERSION );
		}
	}

	public static function menu() {
		add_menu_page( 'かかしAI 連携', 'かかしAI 連携', 'edit_others_posts', 'kakashiai', array( __CLASS__, 'page_violations' ), 'dashicons-shield', 81 );
		add_submenu_page( 'kakashiai', '指摘の一覧', '指摘の一覧', 'edit_others_posts', 'kakashiai', array( __CLASS__, 'page_violations' ) );
		add_submenu_page( 'kakashiai', 'かかしAI 連携の設定', '設定', 'manage_options', 'kakashiai-settings', array( __CLASS__, 'page_settings' ) );
	}

	/* ---------- 操作 ---------- */

	private static function guard( $action, $cap ) {
		if ( ! current_user_can( $cap ) ) {
			wp_die( 'この操作を行う権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kakashiai_' . $action );
	}

	private static function back( $page, $type, $message ) {
		set_transient( 'kakashiai_notice_' . get_current_user_id(), array( $type, $message ), MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=' . $page ) );
		exit;
	}

	public static function handle_connect() {
		self::guard( 'connect', 'manage_options' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- 直前の guard() が権限と nonce を確かめている。
		$key = isset( $_POST['kakashiai_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['kakashiai_key'] ) ) ) : '';
		if ( ! Kakashiai_API::is_valid_key_format( $key ) ) {
			self::back( 'kakashiai-settings', 'error', '接続キーの形が正しくありません。もう一度コピーして貼り付けてください。' );
		}
		// 使えるキーだと確かめてから保存する。
		$status = Kakashiai_API::request( 'GET', 'status', null, 15, $key );
		if ( is_wp_error( $status ) ) {
			self::back( 'kakashiai-settings', 'error', $status->get_error_message() );
		}
		Kakashiai_API::disconnect();
		update_option( Kakashiai_API::KEY_OPTION, $key, false );
		Kakashiai_API::status( true );
		self::back( 'kakashiai-settings', 'success', 'かかしAIに接続しました。' );
	}

	public static function handle_disconnect() {
		self::guard( 'disconnect', 'manage_options' );
		Kakashiai_API::disconnect();
		self::back( 'kakashiai-settings', 'success', '接続を解除しました。接続キーは有効なまま残っています。もう使わない場合は、かかしAIのサイト詳細ページの「WordPress と連携」で「無効にする」を押してください。' );
	}

	public static function handle_verify() {
		self::guard( 'verify', 'manage_options' );
		Kakashiai_API::status( true ); // 確認コードを最新にしてから確かめてもらう。
		$res = Kakashiai_API::request( 'POST', 'verify', array(), 20 );
		Kakashiai_API::clear_cache();
		if ( is_wp_error( $res ) ) {
			self::back( 'kakashiai-settings', 'error', $res->get_error_message() );
		}
		if ( empty( $res['verified'] ) ) {
			if ( isset( $res['reason'] ) && is_string( $res['reason'] ) && false !== strpos( $res['reason'], 'redirect' ) ) {
				self::back( 'kakashiai-settings', 'error', 'トップページが別の URL に転送されるため、確認できませんでした。かかしAIに登録した URL（http/https、www の有無）が、実際のサイトと同じか確かめてください。' );
			}
			self::back( 'kakashiai-settings', 'error', 'まだ確認できませんでした。キャッシュ系のプラグインを使っている場合は、トップページのキャッシュを消してからもう一度お試しください。' );
		}
		self::back( 'kakashiai-settings', 'success', '所有者確認が完了しました。' );
	}

	public static function handle_refresh() {
		self::guard( 'refresh', 'edit_others_posts' );
		Kakashiai_API::clear_cache();
		self::back( 'kakashiai', 'success', '最新の結果を読み込みました。' );
	}

	private static function button( $action, $label, $class = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="kakashiai-inline">';
		echo '<input type="hidden" name="action" value="kakashiai_' . esc_attr( $action ) . '">';
		wp_nonce_field( 'kakashiai_' . $action );
		echo '<button class="button ' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/* ---------- 表示 ---------- */

	private static function notice( $type, $message ) {
		echo '<div class="notice notice-' . esc_attr( $type ) . '"><p>' . esc_html( $message ) . '</p></div>';
	}

	private static function flash() {
		$name = 'kakashiai_notice_' . get_current_user_id();
		$n    = get_transient( $name );
		if ( is_array( $n ) ) {
			delete_transient( $name );
			self::notice( $n[0], $n[1] );
		}
	}

	private static function not_connected() {
		echo '<p>かかしAIに接続されていません。';
		if ( current_user_can( 'manage_options' ) ) {
			echo ' <a href="' . esc_url( admin_url( 'admin.php?page=kakashiai-settings' ) ) . '">設定で接続する</a>';
		}
		echo '</p>';
	}

	/** 接続前の案内。アカウントがないと動かないことを、キーの入力欄より先に伝える。 */
	private static function account_guide() {
		$link = function ( $path, $label ) {
			return '<a target="_blank" rel="noopener noreferrer" href="' . esc_url( 'https://kakashiai.com' . $path ) . '">' . esc_html( $label ) . '</a>';
		};
		echo '<div class="kakashiai-card"><h2>このプラグインを使うには、かかしAIのアカウントが必要です</h2>';
		echo '<p>プラグインだけでは動きません。次の順に用意してください。</p><ol>';
		echo '<li>' . wp_kses_post( $link( '/signup', 'かかしAIに会員登録する' ) ) . '（登録済みの方は' . wp_kses_post( $link( '/signin', 'ログイン' ) ) . '）</li>';
		echo '<li>ダッシュボードの「サイトを追加」で、このサイト（' . esc_html( home_url( '/' ) ) . '）を登録する</li>';
		echo '<li>サイトの「詳細を見る」を開き、「WordPress と連携」で接続キーを発行する</li>';
		echo '<li>発行したキーを下の欄に貼り付けて、「接続する」を押す</li></ol></div>';
	}

	private static function pager( $page, $pages ) {
		if ( $pages < 2 ) {
			return;
		}
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', admin_url( 'admin.php?page=kakashiai' ) ),
				'format'    => '',
				'current'   => $page,
				'total'     => $pages,
				'prev_text' => '‹ 前へ',
				'next_text' => '次へ ›',
			)
		);
		echo '<nav class="kakashiai-pager" aria-label="指摘の一覧のページ">' . wp_kses_post( $links ) . '</nav>';
	}

	private static function date( $iso ) {
		$t = is_string( $iso ) ? strtotime( $iso ) : false;
		return $t ? wp_date( 'Y年n月j日', $t ) : '—';
	}

	public static function page_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>かかしAI 連携の設定</h1>';
		self::flash();
		if ( ! Kakashiai_API::is_connected() ) {
			self::account_guide();
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="kakashiai_connect">';
			wp_nonce_field( 'kakashiai_connect' );
			echo '<p><label for="kakashiai_key"><strong>接続キー</strong></label></p>';
			echo '<p><input type="password" id="kakashiai_key" name="kakashiai_key" class="regular-text" autocomplete="off" required></p>';
			echo '<p class="description">発行したキー（kkwp_ で始まる文字）を貼り付けてください。</p>';
			submit_button( '接続する' );
			echo '</form></div>';
			return;
		}
		$s = Kakashiai_API::status( true );
		if ( is_wp_error( $s ) ) {
			self::notice( 'error', $s->get_error_message() );
		} else {
			if ( Kakashiai_Violations::is_other_host( $s['site']['url'] ) ) {
				self::notice( 'warning', 'このキーは ' . $s['site']['url'] . ' 用です。今の WordPress（' . home_url() . '）とはドメインが違います。公開サイトと WordPress を分けている構成（ヘッドレスなど）なら、このまま使えます。その場合の所有者確認は、かかしAIのサイト詳細ページから行ってください。' );
			}
			$verified = in_array( $s['verification']['status'], array( 'verified', 'exempt' ), true );
			echo '<table class="form-table" role="presentation"><tbody>';
			$rows = array(
				'サイト'               => $s['site']['url'],
				'プラン'               => $s['plan']['label'],
				'所有者確認'           => $verified ? '完了' : '未完了',
				'前回の巡回'           => isset( $s['last_check']['checked_at'] ) ? self::date( $s['last_check']['checked_at'] ) : 'まだありません',
				'公開前チェックの残り' => (int) $s['draft_checks_left'] . '回（かかしAIのアカウント全体で共通）',
			);
			foreach ( $rows as $label => $value ) {
				echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( ! $verified && ! Kakashiai_Violations::is_other_host( $s['site']['url'] ) ) {
				echo '<p>確認用のタグはトップページに入っています。ボタンを押すと所有者確認が完了します。</p>';
				self::button( 'verify', '所有者確認をする', 'button-primary' );
			}
		}
		if ( defined( 'KAKASHIAI_KEY' ) ) {
			echo '<p class="description">接続キーは wp-config.php で設定されています。</p>';
		} else {
			self::button( 'disconnect', '接続を解除する' );
			echo '<p class="description">解除しても、接続キーは有効なまま残ります。もう使わないキーは、かかしAIのサイト詳細ページで無効にしてください。</p>';
		}
		echo '</div>';
	}

	public static function page_violations() {
		if ( ! kakashiai_can_use() ) {
			return;
		}
		echo '<div class="wrap"><h1>かかしAI：指摘の一覧</h1>';
		self::flash();
		if ( ! Kakashiai_API::is_connected() ) {
			self::not_connected();
			echo '</div>';
			return;
		}
		$status = Kakashiai_API::status();
		$data   = Kakashiai_API::violations();
		if ( is_wp_error( $status ) || is_wp_error( $data ) ) {
			self::notice( 'error', is_wp_error( $data ) ? $data->get_error_message() : $status->get_error_message() );
			self::button( 'refresh', 'もう一度読み込む' );
			echo '</div>';
			return;
		}
		$groups  = Kakashiai_Violations::grouped( $data );
		$total   = count( Kakashiai_Violations::items( $data ) );
		$suggest = ! empty( $data['suggestions'] );

		echo '<p>前回の巡回: ' . esc_html( isset( $status['last_check']['checked_at'] ) ? self::date( $status['last_check']['checked_at'] ) : 'まだありません' );
		echo '　確認したページ: ' . (int) $data['pages_checked'] . '　指摘: ' . count( $groups ) . '件';
		if ( $total > count( $groups ) ) {
			echo '（同じ文をまとめる前は ' . (int) $total . '件）';
		}
		echo '</p><div class="kakashiai-actions">';
		self::button( 'refresh', '最新の結果を読み込む' );
		echo '<a class="button" target="_blank" rel="noopener noreferrer" href="' . esc_url( $status['dashboard_url'], array( 'https' ) ) . '">かかしAIで見る</a></div>';
		if ( ! $suggest ) {
			echo '<p class="description">修正例は有料プランで表示されます。</p>';
		}
		if ( ! $groups ) {
			echo '<p>' . ( (int) $data['pages_checked'] > 0 ? 'いま出ている指摘はありません。' : 'まだ巡回の結果がありません。' ) . '</p>';
		}
		$pages = max( 1, (int) ceil( count( $groups ) / self::PER_PAGE ) );
		$page  = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page  = min( $pages, max( 1, $page ) );
		$from  = ( $page - 1 ) * self::PER_PAGE;
		$shown = array_slice( $groups, $from, self::PER_PAGE );
		if ( $pages > 1 ) {
			echo '<p>' . count( $groups ) . '件中 ' . (int) ( $from + 1 ) . '〜' . (int) ( $from + count( $shown ) ) . '件目</p>';
			self::pager( $page, $pages );
		}
		foreach ( $shown as $g ) {
			echo '<div class="kakashiai-card"><h2>' . wp_kses_post( Kakashiai_Violations::badge( $g['severity'] ) ) . ' ' . esc_html( $g['rule_name'] ) . '</h2>';
			Kakashiai_Violations::render_body( $g, $suggest );
			echo '<p class="kakashiai-pages"><strong>出ているページ（' . count( $g['pages'] ) . '）</strong></p><ul>';
			foreach ( $g['pages'] as $url ) {
				$post_id = Kakashiai_Violations::find_post( $url );
				echo '<li><a target="_blank" rel="noopener noreferrer" href="' . esc_url( $url, array( 'http', 'https' ) ) . '">' . esc_html( rawurldecode( $url ) ) . '</a>';
				if ( $post_id && current_user_can( 'edit_post', $post_id ) ) {
					echo ' — <a href="' . esc_url( get_edit_post_link( $post_id ) ) . '">編集</a>';
				}
				echo '</li>';
			}
			echo '</ul></div>';
		}
		self::pager( $page, $pages );
		if ( ! empty( $status['disclaimer'] ) && is_string( $status['disclaimer'] ) ) {
			echo '<p class="description">' . esc_html( $status['disclaimer'] ) . '</p>';
		}
		echo '</div>';
	}

	public static function widget() {
		if ( kakashiai_can_use() && Kakashiai_API::is_connected() ) {
			wp_add_dashboard_widget( 'kakashiai', 'かかしAI', array( __CLASS__, 'render_widget' ) );
		}
	}

	public static function render_widget() {
		$s = Kakashiai_API::status();
		$v = Kakashiai_API::violations();
		if ( is_wp_error( $s ) || is_wp_error( $v ) ) {
			echo '<p>' . esc_html( is_wp_error( $s ) ? $s->get_error_message() : $v->get_error_message() ) . '</p>';
			return;
		}
		$count = array( 'high' => 0, 'medium' => 0, 'low' => 0 );
		foreach ( Kakashiai_Violations::grouped( $v ) as $g ) {
			++$count[ $g['severity'] ];
		}
		echo '<p>前回の巡回: ' . esc_html( isset( $s['last_check']['checked_at'] ) ? self::date( $s['last_check']['checked_at'] ) : 'まだありません' ) . '</p><p>';
		foreach ( $count as $sev => $n ) {
			echo wp_kses_post( Kakashiai_Violations::badge( $sev ) ) . ' ' . (int) $n . '件　';
		}
		echo '</p><p><a href="' . esc_url( admin_url( 'admin.php?page=kakashiai' ) ) . '">指摘を見る</a></p>';
	}

	public static function columns() {
		if ( ! kakashiai_can_use() || ! Kakashiai_API::is_connected() ) {
			return;
		}
		foreach ( Kakashiai_Editor::post_types() as $type ) {
			add_filter(
				"manage_{$type}_posts_columns",
				function ( $cols ) {
					$cols['kakashiai'] = 'かかしAI';
					return $cols;
				}
			);
			add_action(
				"manage_{$type}_posts_custom_column",
				function ( $col, $post_id ) {
					if ( 'kakashiai' !== $col || 'publish' !== get_post_status( $post_id ) ) {
						return;
					}
					$hits = Kakashiai_Violations::for_post( $post_id );
					if ( is_wp_error( $hits ) || ! $hits ) {
						echo '—';
						return;
					}
					echo wp_kses_post( Kakashiai_Violations::badge( $hits[0]['severity'] ) ) . ' ' . count( $hits ) . '件';
				},
				10,
				2
			);
		}
	}
}
