=== KakashiAI Connect ===
Contributors: mitsunobuk
Tags: medical, clinic, advertising, compliance, japanese
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Review Japanese medical advertising guideline findings from KakashiAI and check drafts before publishing. A KakashiAI account is required.

== Description ==

KakashiAI is a web service that checks the websites of clinics and dental offices in Japan against the medical advertising guidelines published by the Ministry of Health, Labour and Welfare. This plugin connects your site to that service. The plugin interface is in Japanese.

**A KakashiAI account is required.** The plugin does not work on its own.

* See the findings from the latest KakashiAI check, grouped by sentence, with links to the affected posts
* See the findings for a post in the editor and in the post list
* Check the title and text of a draft before you publish it (block editor and classic editor)
* See the sentences in question highlighted in the editor, and jump to each one. Highlights are only drawn on screen and are never saved in your posts
* Confirm site ownership without editing your theme

The plugin never edits your posts. Results come from AI and are a first screening only, not legal advice. Please ask a qualified professional for the final decision.

The number of checks, and whether suggested rewrites are included, depend on your KakashiAI plan. These are provided by the service, not locked inside the plugin.

= 日本語 =

かかしAIは、クリニック・歯科医院のホームページを、厚生労働省の医療広告ガイドラインに照らしてAIで確認するサービスです。このプラグインを入れると、WordPress の管理画面で次のことができます。

* かかしAIの巡回で見つかった指摘を一覧で見る
* 編集画面と投稿一覧で、その記事への指摘を見る
* 記事を公開する前に、タイトルと本文をチェックする
* 指摘された文に色を付けて表示し、その場所へ移動する（色は画面に出すだけで、記事には保存されません）
* テーマを編集せずに、サイトの所有者確認をする

**利用には、かかしAIのアカウントが必要です。** プラグインだけでは動きません。記事を自動で書き換えることはありません。

AIによる一次確認であり、違反の有無を確定するものではありません。最終的な判断は専門家にご確認ください。

== External services ==

This plugin relies on KakashiAI (https://kakashiai.com), a service operated by M Design, the author of this plugin. Nothing is sent until an administrator enters a connection key.

After you connect, your WordPress server sends requests to https://kakashiai.com in these cases:

* **Connecting, and opening the settings page, the findings page, the dashboard, the post list or the editor:** the connection key is sent to read your site status and findings. Results are cached for up to 15 minutes.
* **Pressing the ownership confirmation button:** the connection key is sent. KakashiAI then reads the confirmation meta tag on your front page. While the plugin is connected, this tag is printed on your front page.
* **Pressing the draft check button in the editor:** the connection key and the title and text of the post you are editing are sent. Images are not sent. KakashiAI passes the text to Anthropic, PBC (United States), whose AI performs the check. KakashiAI does not store the text in its database; it records the time, the score and the number of findings. Do not include personal information.

Every request also carries the plugin version and, as with any connection, the IP address of your server.

* KakashiAI: [Terms of Use](https://kakashiai.com/terms), [Privacy Policy](https://kakashiai.com/privacy)
* Anthropic: [Commercial Terms](https://www.anthropic.com/legal/commercial-terms), [Privacy Policy](https://www.anthropic.com/legal/privacy)

日本語: 接続キーを登録するまで、外部には何も送りません。「公開前チェックをする」を押すと、編集中のタイトルと本文がかかしAIに送られ、外部のAIサービスが判定します。個人情報は入れないでください。

== Installation ==

1. Create an account at [kakashiai.com](https://kakashiai.com/signup) and add your site.
2. Open the site details in the KakashiAI dashboard and issue a connection key.
3. Install and activate this plugin.
4. Open the KakashiAI settings page in the WordPress admin menu, paste the key and connect.

== Frequently Asked Questions ==

= Is a paid plan required? =

No. Findings are shown on the free plan too. Suggested rewrites are part of the paid plans, and the number of draft checks depends on your account.

= Who can use it? =

Administrators can connect and disconnect the site. Administrators and editors can see findings and check drafts.

= Does it change my posts? =

No. It only reads them.

= The highlights do not appear. Why? =

Highlights work in the block editor and in the Visual tab of the classic editor, in recent versions of Chrome, Edge, Safari and Firefox. They do not appear in the code editor, the Text tab or page builders. The list of findings is shown in every case.

= How do I remove my data from WordPress? =

Deleting the plugin removes the connection key and cached results from your site. The key itself stays valid until you disable it in the KakashiAI dashboard.

== Screenshots ==

1. Checking a draft in the block editor. The sentences in question are highlighted. / 編集画面での公開前チェック
2. Findings from the latest KakashiAI check. / 指摘の一覧

== Changelog ==

= 0.3.0 =
* Highlight the sentences in question in the block editor and the classic editor, and jump to each one.
* Highlight findings from the latest KakashiAI check when you open a published post.
* Explain that text inside images is not checked, and that a connection key stays valid after you disconnect.

= 0.2.0 =
* First version prepared for the WordPress.org plugin directory.
