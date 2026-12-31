<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'kakashiai_key' );
delete_option( 'kakashiai_verification_token' );
delete_transient( 'kakashiai_status' );
delete_transient( 'kakashiai_violations' );
