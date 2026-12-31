<?php
defined( 'ABSPATH' ) || exit;

/** かかしAI との通信。接続キーはここ（サーバー側）でだけ使い、ブラウザには渡さない。 */
class Kakashiai_API {
	const KEY_OPTION   = 'kakashiai_key';
	const TOKEN_OPTION = 'kakashiai_verification_token';

	public static function key() {
		return defined( 'KAKASHIAI_KEY' ) ? (string) KAKASHIAI_KEY : (string) get_option( self::KEY_OPTION, '' );
	}

	public static function is_connected() {
		return '' !== self::key();
	}

	public static function is_valid_key_format( $key ) {
		return 1 === preg_match( '/^kkwp_[A-Za-z0-9_-]{43}$/D', $key );
	}

	/** @return array|WP_Error */
	public static function request( $method, $path, $body = null, $timeout = 15, $key = null ) {
		$args = array(
			'method'      => $method,
			'timeout'     => $timeout,
			'redirection' => 0, // 転送先に接続キーを送らない。
			'headers'     => array(
				'Authorization' => 'Bearer ' . ( null === $key ? self::key() : $key ),
				'Accept'        => 'application/json',
			),
			'user-agent'  => 'KakashiAI-WordPress/' . KAKASHIAI_VERSION,
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$res = wp_remote_request( KAKASHIAI_API_BASE . '/api/wp/v1/' . $path, $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'kakashiai_network', 'かかしAIに接続できませんでした。時間をおいてもう一度お試しください。' );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $data ) ) {
			$message = is_array( $data ) && ! empty( $data['message'] ) && is_string( $data['message'] )
				? $data['message']
				: 'かかしAIから正しい応答がありませんでした（' . $code . '）。';
			return new WP_Error( 'kakashiai_api', $message, array( 'status' => $code ) );
		}
		return $data;
	}

	/** @return array|WP_Error */
	public static function status( $fresh = false ) {
		return self::cached( 'status', 5 * MINUTE_IN_SECONDS, $fresh );
	}

	/** @return array|WP_Error */
	public static function violations( $fresh = false ) {
		return self::cached( 'violations', 15 * MINUTE_IN_SECONDS, $fresh );
	}

	private static function cached( $path, $ttl, $fresh ) {
		if ( ! self::is_connected() ) {
			return new WP_Error( 'kakashiai_not_connected', 'かかしAIに接続されていません。' );
		}
		$name = 'kakashiai_' . $path;
		if ( ! $fresh ) {
			$hit = get_transient( $name );
			if ( is_array( $hit ) ) {
				return $hit;
			}
			// 接続できないときに、画面を開くたびに待たされないようにする。
			if ( is_string( $hit ) && '' !== $hit ) {
				return new WP_Error( 'kakashiai_api', $hit );
			}
		}
		$data = self::request( 'GET', $path );
		if ( is_wp_error( $data ) ) {
			set_transient( $name, $data->get_error_message(), MINUTE_IN_SECONDS );
			return $data;
		}
		set_transient( $name, $data, $ttl );
		if ( 'status' === $path && ! empty( $data['verification']['token'] ) ) {
			update_option( self::TOKEN_OPTION, sanitize_text_field( $data['verification']['token'] ), true );
		}
		return $data;
	}

	public static function clear_cache() {
		delete_transient( 'kakashiai_status' );
		delete_transient( 'kakashiai_violations' );
	}

	public static function disconnect() {
		delete_option( self::KEY_OPTION );
		delete_option( self::TOKEN_OPTION );
		self::clear_cache();
	}

	/** 所有者確認のメタタグ。定期的な再確認にも使われるので、確認後も出し続ける。 */
	public static function print_verification_tag() {
		if ( ! is_front_page() && ! is_home() ) {
			return;
		}
		$token = get_option( self::TOKEN_OPTION, '' );
		if ( '' !== $token ) {
			echo '<meta name="kakashiai-verification" content="' . esc_attr( $token ) . '">' . "\n";
		}
	}
}
