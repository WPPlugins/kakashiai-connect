<?php
/**
 * Plugin Name:       KakashiAI Connect
 * Plugin URI:        https://kakashiai.com/
 * Description:       医療広告ガイドラインの指摘を WordPress の管理画面で確認し、公開前の記事をチェックします。利用には、かかしAIのアカウントが必要です。
 * Version:           0.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            かかしAI
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kakashiai-connect
 */

defined( 'ABSPATH' ) || exit;

// 手渡しで配った旧版（フォルダ名 kakashiai）と同時に動かすと、クラスの重複でサイトが止まる。
// 旧版が有効なあいだは何もせず、停止をお願いする。
if ( defined( 'KAKASHIAI_VERSION' ) || in_array( 'kakashiai/kakashiai.php', (array) get_option( 'active_plugins', array() ), true ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-warning"><p>以前お渡しした「かかしAI 連携」が有効なため、KakashiAI Connect は動いていません。以前のプラグインを停止して削除し、接続キーを登録し直してください。</p></div>';
			}
		}
	);
	return;
}

define( 'KAKASHIAI_VERSION', '0.2.0' );
define( 'KAKASHIAI_FILE', __FILE__ );
// 接続先は画面から変えられない。開発時だけ wp-config.php で上書きする。
defined( 'KAKASHIAI_API_BASE' ) || define( 'KAKASHIAI_API_BASE', 'https://kakashiai.com' );

require_once __DIR__ . '/includes/class-kakashiai-api.php';
require_once __DIR__ . '/includes/class-kakashiai-violations.php';
require_once __DIR__ . '/includes/class-kakashiai-admin.php';
require_once __DIR__ . '/includes/class-kakashiai-editor.php';

add_action( 'wp_head', array( 'Kakashiai_API', 'print_verification_tag' ), 1 );
Kakashiai_Editor::init();
if ( is_admin() ) {
	Kakashiai_Admin::init();
}

// if で囲むのは、上の return より先に関数だけ登録されて旧版と重複するのを防ぐため。
if ( ! function_exists( 'kakashiai_can_use' ) ) {
	/** 指摘を見たり公開前チェックを使ったりできる人（既定は編集者以上）。 */
	function kakashiai_can_use() {
		return current_user_can( 'edit_others_posts' );
	}
}
