<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plain-text, append-only transaction log -- one .txt file per calendar
 * day (named YYYY-MM-DD.txt), every line timestamped.
 *
 * Deliberately stored at wp-content/booking-logs/ -- a SIBLING of
 * wp-content/plugins/govetty-booking/, not a subfolder of it. Updating the
 * plugin (reinstalling the zip, which overwrites everything under the
 * plugin's own directory) never touches anything outside that directory,
 * so logs survive every update. Do not move this under
 * GOVETTY_BOOKING_PATH for the same reason.
 *
 * Off by default -- controlled by Govetty_Settings::is_logging_enabled()
 * ("Enable transaction logging" on the Settings screen). When off, log()
 * is a single get_option() check and returns immediately.
 *
 * PII NOTE: entries can include customer phone numbers and names, at the
 * same level of detail this plugin already stores in its own DB tables
 * (see Govetty_Data_Store's docblock -- this is not a new category of
 * data collection, just a second, human-readable record of it). The
 * directory ships with an .htaccess + index.php to block direct web
 * access on Apache. If this site runs on Nginx (or anything else that
 * doesn't honor .htaccess), /wp-content/booking-logs/ needs an equivalent
 * server-block deny rule -- that's outside what a WordPress plugin can
 * configure, so flag it to whoever manages the server before relying on
 * this in production. OTP codes themselves are never logged.
 */
class Govetty_Logger {

	const DIR_NAME = 'booking-logs';

	private static $request_id;

	/**
	 * @param string $event Short UPPER_SNAKE event name, e.g. 'otp_verify'.
	 * @param array  $data  Arbitrary JSON-encodable context for the event.
	 */
	public static function log( $event, $data = array() ) {
		if ( ! Govetty_Settings::is_logging_enabled() ) {
			return;
		}

		$dir = self::dir_path();
		if ( ! self::ensure_dir( $dir ) ) {
			return; // Can't write -- logging must never break the request it's observing.
		}

		if ( ! array_key_exists( 'is_error', $data ) ) {
			$data['is_error'] = ( isset( $data['status'] ) && (int) $data['status'] >= 400 )
				|| (bool) preg_match( '/(?:failed|error|rejected)$/i', (string) $event );
		}
		$context = self::request_context( $data, $event );
		$data    = self::redact_sensitive( $data );
		$data    = array_merge( $data, $context );
		$file = trailingslashit( $dir ) . gmdate( 'Y-m-d' ) . '.txt';
		$line = sprintf(
			'[%s] %s %s',
			current_time( 'mysql' ),
			strtoupper( $event ),
			wp_json_encode( $data )
		);

		// FILE_APPEND + LOCK_EX: safe for concurrent requests hitting the
		// same day's file at once, which is the normal case on PHP-FPM.
		// @-suppressed deliberately -- a logging failure (disk full,
		// permissions changed underneath us) must not surface as a fatal
		// error on a real customer-facing request.
		@file_put_contents( $file, $line . PHP_EOL, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	public static function customer_reference( $phone = '', $token = '' ) {
		$phone = preg_replace( '/\D+/', '', (string) $phone );
		if ( ! $phone && $token && class_exists( 'Govetty_Customer_Session' ) ) {
			$meta  = get_transient( 'govetty_token_meta_' . md5( (string) $token ) );
			$phone = preg_replace( '/\D+/', '', (string) ( $meta['phone'] ?? '' ) );
		}

		if ( $phone ) {
			return substr( hash_hmac( 'sha256', $phone, wp_salt( 'auth' ) ), 0, 16 );
		}
		if ( $token ) {
			return substr( hash_hmac( 'sha256', (string) $token, wp_salt( 'auth' ) ), 0, 16 );
		}

		return null;
	}

	private static function request_context( $data, $event ) {
		if ( null === self::$request_id ) {
			self::$request_id = wp_generate_uuid4();
		}

		$group_id = isset( $_SERVER['HTTP_X_GOVETTY_LOG_GROUP_ID'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_GOVETTY_LOG_GROUP_ID'] ) )
			: '';
		if ( ! preg_match( '/^[a-f0-9-]{36}$/i', $group_id ) ) {
			$group_id = null;
		}

		$page = isset( $_SERVER['HTTP_X_GOVETTY_PAGE'] )
			? wp_unslash( $_SERVER['HTTP_X_GOVETTY_PAGE'] )
			: ( $_SERVER['HTTP_REFERER'] ?? '' );
		$page = is_string( $page ) ? wp_parse_url( $page, PHP_URL_PATH ) : '';
		$page = is_string( $page ) && '/' === substr( $page, 0, 1 )
			? substr( sanitize_text_field( $page ), 0, 200 )
			: null;

		$screen = isset( $_SERVER['HTTP_X_GOVETTY_SCREEN'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_GOVETTY_SCREEN'] ) )
			: '';
		if ( ! preg_match( '/^[a-zA-Z0-9._-]{1,80}$/', $screen ) ) {
			$screen = null;
		}

		$request = is_array( $data['request'] ?? null ) ? $data['request'] : array();
		$token   = (string) ( $request['customer_token'] ?? Govetty_Customer_Session::get_token() );
		$meta    = $token ? get_transient( 'govetty_token_meta_' . md5( $token ) ) : false;
		$meta    = is_array( $meta ) ? $meta : array();
		$phone   = (string) ( $data['phone'] ?? ( $request['phone'] ?? ( $meta['phone'] ?? '' ) ) );
		$digits  = preg_replace( '/\D+/', '', $phone );
		$ip      = (string) ( $data['ip'] ?? ( $request['user_ip'] ?? '' ) );
		$issued = absint( $meta['token_issued_at'] ?? 0 );
		$expires = $issued ? $issued + ( 30 * DAY_IN_SECONDS ) : 0;
		$api_customer_id = $data['api_customer_id']
			?? $data['customer_id']
			?? $meta['customer_id']
			?? null;
		$customer_id_source = ( isset( $data['api_customer_id'] ) && null !== $data['api_customer_id'] )
			|| ( isset( $data['customer_id'] ) && null !== $data['customer_id'] )
			? 'api_response'
			: ( isset( $meta['customer_id'] ) ? 'session_metadata' : 'unavailable' );

		$token_validity = 'not_checked';
		$token_expired  = null;
		if ( 'api_exchange' === $event && $token ) {
			$token_validity = self::api_token_validity( $data );
			if ( 'accepted' === $token_validity ) {
				$token_expired = false;
			} elseif ( 'explicitly_expired' === $token_validity ) {
				$token_expired = true;
			}
		}

		return array(
			'log_group_id'             => $group_id,
			'request_id'               => self::$request_id,
			'page'                     => $page,
			'screen'                   => $screen,
			'customer_ref'             => self::customer_reference( $phone, $token ),
			'customer_ref_source'      => $digits ? 'phone' : ( $token ? 'token' : null ),
			'phone_last4'              => $digits ? substr( $digits, -4 ) : null,
			'ip_ref'                   => $ip ? substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 16 ) : null,
			'token_present'            => (bool) $token,
			'token_ref'                => $token ? substr( hash_hmac( 'sha256', $token, wp_salt( 'auth' ) ), 0, 16 ) : null,
			'token_meta_found'         => (bool) $meta,
			'token_age_seconds'        => $issued ? max( 0, time() - $issued ) : null,
			'plugin_cookie_expires_at' => $expires ? gmdate( 'c', $expires ) : null,
			'plugin_cookie_lifetime'   => $expires ? ( time() <= $expires ? 'within_plugin_30_day_lifetime' : 'past_plugin_expiry' ) : 'unknown',
			'api_token_validity'       => $token_validity,
			'api_token_expired'        => $token_expired,
			'api_customer_id'          => null !== $api_customer_id ? sanitize_text_field( (string) $api_customer_id ) : null,
			'api_customer_id_source'   => $customer_id_source,
		);
	}

	private static function api_token_validity( $data ) {
		$status   = (int) ( $data['status'] ?? 0 );
		$response = $data['response'] ?? '';
		$body     = is_string( $response ) ? json_decode( $response, true ) : $response;
		$message  = is_array( $body )
			? strtolower( (string) ( $body['message'] ?? $body['error'] ?? '' ) )
			: strtolower( (string) $response );

		if ( preg_match( '/(?:token|session)[^.\n]{0,30}expired|expired[^.\n]{0,30}(?:token|session)/', $message ) ) {
			return 'explicitly_expired';
		}
		if ( false !== strpos( $message, 'customer_not_found' ) ) {
			return 'rejected_customer_not_found';
		}
		if ( is_array( $body ) && ( 'error' === strtolower( (string) ( $body['status'] ?? '' ) ) || ! empty( $body['error'] ) ) ) {
			return 'rejected_reason_unknown';
		}
		if ( $status >= 200 && $status < 400 ) {
			return 'accepted';
		}
		if ( $status >= 400 ) {
			return 'rejected_reason_unknown';
		}

		return 'unknown';
	}

	private static function redact_sensitive( $data, $parent_key = '' ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		$sensitive_keys = array(
			'address',
			'address_line_1',
			'address_line_2',
			'api_token',
			'birth_date',
			'chip',
			'city',
			'code',
			'contact_phone',
			'customer_token',
			'customer_name',
			'date_of_birth',
			'dob',
			'email',
			'first_name',
			'formatted_address',
			'full_name',
			'gender',
			'ip',
			'last_name',
			'mobile',
			'name',
			'phone',
			'pet_name',
			'postal_code',
			'postcode',
			'street',
			'telephone',
			'token',
			'user_ip',
			'zip',
		);
		foreach ( $data as $key => $value ) {
			$key_name = is_string( $key ) ? strtolower( $key ) : '';
			if ( in_array( $key_name, $sensitive_keys, true ) || 'customer_id' === $key_name || ( 'customer' === $parent_key && 'id' === $key_name ) ) {
				$data[ $key ] = '[redacted]';
			} elseif ( 'response' === $key_name && is_string( $value ) ) {
				$decoded     = json_decode( $value, true );
				$data[ $key ] = is_array( $decoded )
					? wp_json_encode( self::redact_sensitive( $decoded ) )
					: $value;
			} elseif ( is_array( $value ) ) {
				$data[ $key ] = self::redact_sensitive( $value, $key_name );
			}
		}
		return $data;
	}

	public static function dir_path() {
		return WP_CONTENT_DIR . '/' . self::DIR_NAME;
	}

	/**
	 * Ensures the log directory exists and is locked down. Called lazily
	 * on first log() rather than only on plugin activation, so turning
	 * logging on mid-flight (no deactivate/reactivate needed) still works,
	 * and so a directory accidentally deleted from the server gets its
	 * protection files restored the next time something is logged.
	 */
	private static function ensure_dir( $dir ) {
		if ( ! file_exists( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$htaccess = trailingslashit( $dir ) . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			// Covers both Apache 2.4 (mod_authz_core) and 2.2-style
			// (mod_access_compat) hosts -- harmless no-op on Nginx, see
			// the class docblock for why Nginx needs a separate rule.
			@file_put_contents( // phpcs:ignore WordPress.PHP.NoSilencedErrors
				$htaccess,
				"<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n"
			);
		}

		$index = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index ) ) {
			@file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		return is_dir( $dir ) && wp_is_writable( $dir );
	}
}
