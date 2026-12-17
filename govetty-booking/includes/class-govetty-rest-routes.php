<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers wp-json/govetty/v1/* routes that proxy to the Marpet CPP API.
 *
 * The browser only ever talks to these routes. They attach the
 * server-side ApiUser credential (via Govetty_Api_Client) and the
 * customer_token cookie (via Govetty_Customer_Session) before forwarding
 * to the real API, so neither secret is ever exposed client-side.
 */
class Govetty_Rest_Routes {

	const NAMESPACE_ = 'govetty/v1';
	const OTP_MAX_ATTEMPTS   = 5;
	const OTP_ATTEMPT_WINDOW = 900;

	public static function register_routes() {
		$routes = array(
			array( 'POST', '/otp/start', array( __CLASS__, 'otp_start' ) ),
			array( 'POST', '/otp/verify', array( __CLASS__, 'otp_verify' ) ),
			array( 'POST', '/logout', array( __CLASS__, 'logout' ) ),
			array( 'GET', '/session/status', array( __CLASS__, 'session_status' ) ),
			array( 'POST', '/register', array( __CLASS__, 'register_customer' ) ),
			array( 'GET', '/info/user', array( __CLASS__, 'info_user' ) ),
			array( 'GET', '/customer/dashboard', array( __CLASS__, 'customer_dashboard' ) ),
			array( 'POST', '/customer/phone-change-request', array( __CLASS__, 'phone_change_request' ) ),
			array( 'GET', '/info/breeds', array( __CLASS__, 'info_breeds' ) ),
			array( 'POST', '/address/validate', array( __CLASS__, 'address_validate' ) ),
			array( 'GET', '/address/suggest', array( __CLASS__, 'address_suggest' ) ),
			array( 'GET', '/address/place', array( __CLASS__, 'address_place' ) ),
			array( 'GET', '/billing/plans', array( __CLASS__, 'billing_get_plans' ) ),
			array( 'POST', '/billing/checkout', array( __CLASS__, 'billing_checkout' ) ),
			array( 'GET', '/slot/available', array( __CLASS__, 'slot_available' ) ),
			array( 'POST', '/slot/reserve', array( __CLASS__, 'slot_reserve' ) ),
			array( 'POST', '/slot/book', array( __CLASS__, 'slot_book' ) ),
			array( 'POST', '/customer/attach-pet', array( __CLASS__, 'attach_pet' ) ),
			array( 'POST', '/customer/detach-pet', array( __CLASS__, 'detach_pet' ) ),
			array( 'GET', '/conference-token', array( __CLASS__, 'conference_token' ) ),
			array( 'POST', '/image/upload', array( __CLASS__, 'image_upload' ) ),
			array( 'GET', '/image/(?P<image_id>\\d+)', array( __CLASS__, 'image_get' ) ),
			array( 'POST', '/image/assign', array( __CLASS__, 'image_assign' ) ),
			array( 'POST', '/billing/confirm-return', array( __CLASS__, 'billing_confirm_return' ) ),
			array( 'POST', '/billing/change-card', array( __CLASS__, 'billing_change_card' ) ),
			array( 'GET', '/billing/card-update-status', array( __CLASS__, 'billing_card_update_status' ) ),
		);

		foreach ( $routes as $route ) {
			list( $method, $path, $handler ) = $route;
			register_rest_route(
				self::NAMESPACE_,
				$path,
				array(
					'methods'             => $method,
					'callback'            => $handler,
					// Logout only clears the caller's own cookie, while
					// session/status only returns whether that cookie exists.
					// Both are safe without a nonce and must work on cached
					// pages whose localized nonce may have expired.
					'permission_callback' => in_array( $path, array( '/logout', '/session/status' ), true )
						? '__return_true'
						: array( __CLASS__, 'check_nonce' ),
				)
			);
		}
	}

	/**
	 * Basic CSRF check via WordPress's standard REST nonce.
	 *
	 * This is a reasonable v1 default, but WP nonces for logged-out
	 * visitors are weaker than for authenticated users. For anything that
	 * moves money or PII, pair this with Origin/Referer validation and
	 * keep the CPP API's own rate limiting (e.g. on /otp/start) as a
	 * second line of defense.
	 */
	public static function check_nonce( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'govetty_bad_nonce', 'Invalid or missing nonce.', array( 'status' => 403 ) );
		}
		return true;
	}

	// ---------------------------------------------------------------------
	// OTP
	// ---------------------------------------------------------------------

	public static function otp_start( WP_REST_Request $request ) {
		$phone = sanitize_text_field( (string) $request->get_param( 'phone' ) );
		$ip    = self::get_client_ip( $request );

		$result = self::api_request(
			'POST',
			'/otp/start',
			array(
				'phone'   => $phone,
				'user_ip' => $ip,
			)
		);

		if ( 200 === $result['code'] ) {
			delete_transient( self::otp_attempt_key( $phone ) );
		}

		$log = array(
			'phone'  => $phone,
			'ip'     => $ip,
			'status' => $result['code'],
		);
		if ( 200 !== $result['code'] ) {
			// On failure, record where the request actually went and what
			// the upstream said (truncated) -- a bare status code can't tell
			// a wrong base URL from an undeployed route. No OTP or token is
			// in this POST's response, so this is safe to write out.
			$log['endpoint'] = $result['endpoint'] ?? null;
			$log['response'] = self::redact( mb_substr( (string) ( $result['raw'] ?? '' ), 0, 300 ) );
		}
		Govetty_Logger::log( 'otp_start', $log );

		return self::passthrough( $result );
	}

	public static function otp_verify( WP_REST_Request $request ) {
		$phone = sanitize_text_field( (string) $request->get_param( 'phone' ) );
		$code  = sanitize_text_field( (string) $request->get_param( 'code' ) );
		$key      = self::otp_attempt_key( $phone );
		$attempts = (int) get_transient( $key );

		if ( $attempts >= self::OTP_MAX_ATTEMPTS ) {
			Govetty_Logger::log(
				'otp_verify',
				array(
					'phone'   => $phone,
					'status'  => 429,
					'message' => 'too_many_attempts',
				)
			);
			return new WP_REST_Response(
				array(
					'status'             => 'error',
					'message'            => 'too_many_attempts',
					'attempts_remaining' => 0,
				),
				429
			);
		}

		$result = self::api_request(
			'POST',
			'/otp/verify',
			array(
				'phone' => $phone,
				'code'  => $code,
			)
		);

		if ( 200 === $result['code'] ) {
			delete_transient( $key );
		} elseif ( $result['code'] >= 400 && $result['code'] < 500 ) {
			$attempts = min( self::OTP_MAX_ATTEMPTS, $attempts + 1 );
			set_transient( $key, $attempts, self::OTP_ATTEMPT_WINDOW );
			if ( is_array( $result['body'] ) ) {
				$result['body']['attempts_remaining'] = max( 0, self::OTP_MAX_ATTEMPTS - $attempts );
				if ( $attempts >= self::OTP_MAX_ATTEMPTS ) {
					$result['body']['message'] = 'too_many_attempts';
				}
			}
		}

		if ( 200 === $result['code'] && ! empty( $result['body']['customer']['token'] ) ) {
			$token    = $result['body']['customer']['token'];
			$customer = $result['body']['customer'];
			$pets     = $result['body']['pets'] ?? array();

			Govetty_Customer_Session::set_token( $token );

			// Bridges customer_token -> phone/name/pets for later calls in
			// this same session (e.g. billing_checkout logging, and the
			// customer_dashboard's payment-history lookup below) that only
			// have the token to work with -- the CPP API never echoes phone
			// back on any endpoint, so this is the only place it's available.
			// TTL matches Govetty_Customer_Session's 30-day cookie lifetime
			// (rather than a shorter one) so a returning customer's dashboard
			// can still resolve their phone weeks into the same login,
			// without a WP transient (this can be backed by object cache,
			// which may evict early under memory pressure -- if that
			// happens, the dashboard's payment history just comes back
			// empty rather than erroring; nothing else depends on it).
			set_transient(
				'govetty_token_meta_' . md5( $token ),
				array(
					'phone'          => $phone,
					'first_name'     => $customer['first_name'] ?? '',
					'last_name'      => $customer['last_name'] ?? '',
					'customer_id'    => $customer['customer_id'] ?? ( $customer['id'] ?? ( $result['body']['customer_id'] ?? null ) ),
					'token_issued_at' => time(),
					'pets'           => $pets,
				),
				30 * DAY_IN_SECONDS
			);

			Govetty_Logger::log(
				'login',
				array(
					'status'       => $result['code'],
					'login_method' => 'otp',
					'customer_id'  => $customer['customer_id'] ?? ( $customer['id'] ?? ( $result['body']['customer_id'] ?? null ) ),
					'pet_count'    => count( $pets ),
					'phone'        => $phone,
				)
			);

			Govetty_Data_Store::upsert_customer(
				$phone,
				$customer['first_name'] ?? '',
				$customer['last_name'] ?? '',
				$pets,
				Govetty_Settings::is_mock_mode() ? 1 : 0
			);
		}

		// The API returns a single combined `invalid_or_expired` for both
		// a wrong code and an expired one (confirmed by the backend team --
		// there is no separate "wrong code" vs "expired code" distinction
		// to surface). bookingMachine.js's guard chain already collapses
		// every non-too_many_attempts failure into that one message; don't
		// try to split it further client-side.

		// Deliberately never logs `code` -- it's a short-lived auth secret,
		// not transaction data, and has no business sitting in a plain-text
		// file even for 3 minutes.
		Govetty_Logger::log(
			'otp_verify',
			array(
				'phone'      => $phone,
				'status'     => $result['code'],
				'recognized' => isset( $result['body']['customer'] ) && null !== $result['body']['customer'],
				'message'    => $result['body']['message'] ?? null,
			)
		);

		// Strip only the raw customer token before returning the response.
		// Keep the API's pet fields intact, including v0.8 subscription
		// details shared with /info/user.
		if ( isset( $result['body']['customer']['token'] ) ) {
			unset( $result['body']['customer']['token'] );
		}

		return self::passthrough( $result );
	}

	/**
	 * Use a one-way phone hash so raw phone numbers are never stored as
	 * transient keys. Attempts are cleared only after a new OTP was
	 * successfully sent or a code was verified.
	 */
	private static function otp_attempt_key( $phone ) {
		$normalized_phone = preg_replace( '/\D+/', '', (string) $phone );
		return 'govetty_otp_attempts_' . md5( $normalized_phone );
	}

	/**
	 * Ends the customer's session by clearing the HttpOnly customer_token
	 * cookie. Purely local -- the CPP API doc has no /session/end or
	 * equivalent endpoint to call, and the token itself simply expires or
	 * rotates on the API side on its own schedule, so there's nothing to
	 * revoke upstream. Always returns success; clearing an already-absent
	 * cookie is a no-op, not an error.
	 */
	public static function logout( WP_REST_Request $request ) {
		nocache_headers();

		$token = Govetty_Customer_Session::get_token();
		$meta  = $token ? ( get_transient( 'govetty_token_meta_' . md5( $token ) ) ?: array() ) : array();
		Govetty_Logger::log(
			'logout',
			array(
				'had_cookie' => (bool) $token,
				'phone'      => $meta['phone'] ?? null,
			)
		);

		Govetty_Customer_Session::clear_token();
		return new WP_REST_Response( array( 'status' => 'ok' ), 200 );
	}

	// ---------------------------------------------------------------------
	// Registration
	// ---------------------------------------------------------------------

	public static function register_customer( WP_REST_Request $request ) {
		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) ) {
			return new WP_Error( 'govetty_bad_payload', 'Expected a JSON body.', array( 'status' => 400 ) );
		}

		// Confirmed field set (per client): customer -- name, email, phone,
		// address, flat_number (optional), city, province, country (optional), zip; pet -- name, species (sent as `type`: dog/cat),
		// breed_id, dob, gender. image_id is optional and
		// intentionally omitted by the frontend when no photo was taken
		// (see Registration.jsx). microchip is not mandatory on the API side
		// (confirmed by Bitgem) and is no longer collected by the frontend --
		// do not add/remove fields here beyond what's confirmed.
		$result = self::api_request( 'POST', '/register', $payload );

		if ( 200 === $result['code'] && ! empty( $result['body']['pets'] ) ) {
			// /register's response only returns {pet_id, name} per pet --
			// merge in the type/etc. from what was actually submitted so the
			// local log has a complete-enough snapshot. token_amount is
			// always 0 here; a brand-new pet has no call balance yet.
			$submitted_pets = (array) ( $payload['pets'] ?? array() );
			$pets           = array();
			foreach ( $result['body']['pets'] as $i => $returned_pet ) {
				$pets[] = array(
					'id'           => $returned_pet['pet_id'] ?? 0,
					'name'         => $returned_pet['name'] ?? '',
					'type'         => $submitted_pets[ $i ]['type'] ?? '',
					'token_amount' => 0,
					'image_id'     => $submitted_pets[ $i ]['image_id'] ?? null,
				);
			}

			Govetty_Data_Store::upsert_customer(
				sanitize_text_field( (string) ( $payload['phone'] ?? '' ) ),
				sanitize_text_field( (string) ( $payload['first_name'] ?? '' ) ),
				sanitize_text_field( (string) ( $payload['last_name'] ?? '' ) ),
				$pets,
				Govetty_Settings::is_mock_mode() ? 1 : 0
			);

			Govetty_Logger::log(
				'register',
				array(
					'phone'     => $payload['phone'] ?? '',
					'name'      => trim( ( $payload['first_name'] ?? '' ) . ' ' . ( $payload['last_name'] ?? '' ) ),
					'pet_count' => count( $pets ),
				)
			);
		} elseif ( 200 !== $result['code'] ) {
			Govetty_Logger::log(
				'register_failed',
				array(
					'phone'   => $payload['phone'] ?? '',
					'status'  => $result['code'],
					'message' => $result['body']['message'] ?? ( $result['body']['error'] ?? null ),
				)
			);
		}

		// TODO(temporary-workaround): /register's documented response
		// (customer_id + pets) does not include a customer_token, and
		// /otp/verify returns customer: null for unrecognized numbers --
		// i.e. before registration. As documented today there's no way to
		// obtain a token in the same request as registering. The client has
		// explicitly confirmed this is a TEMPORARY state, not the final
		// architecture -- the frontend currently works around it by
		// re-running /otp/start + /otp/verify silently for the same phone
		// right after a successful registration (see bookingMachine.js,
		// the `registering` state's onDone handler, otpPurpose:
		// 'postRegistration'). DO NOT treat this second OTP round-trip as
		// permanent design -- remove it once /register (or an equivalent
		// endpoint) returns a token directly, and simplify the state
		// machine accordingly at that point.
		return self::passthrough( $result );
	}

	// ---------------------------------------------------------------------
	// Info
	// ---------------------------------------------------------------------

	public static function session_status( WP_REST_Request $request ) {
		$response = new WP_REST_Response(
			array( 'logged_in' => (bool) Govetty_Customer_Session::get_token() ),
			200
		);
		$response->header( 'Cache-Control', 'no-store, private, max-age=0' );
		return $response;
	}

	public static function info_user( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}
		$result = self::api_request( 'GET', '/info/user', array( 'customer_token' => $token ) );
		return self::passthrough( $result );
	}

	/**
	 * Consolidated payload for the Personal Area dashboard: live profile +
	 * pets from the CPP API, plus this widget's own local payment/checkout
	 * history (the CPP API has no purchase-history endpoint -- see
	 * Govetty_Data_Store's docblock on why that log exists and what its
	 * "returned_success" status does and doesn't mean).
	 *
	 * Pet details come from /info/user, including subscription_type,
	 * subscription_active, and subscription_renewal_date; the plugin adds
	 * dates for bookings confirmed through its own slot-book proxy. Fields
	 * collected only at registration time (breed, dob) aren't echoed back
	 * or persisted here.
	 */
	public static function customer_dashboard( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}

		$result = self::api_request( 'GET', '/info/user', array( 'customer_token' => $token ) );
		if ( 200 !== $result['code'] || empty( $result['body']['customer'] ) ) {
			return self::passthrough( $result );
		}

		$customer    = $result['body']['customer'];
		$pets        = $result['body']['pets'] ?? array();
		$booking_key = self::booking_customer_key( $token );
		$bookings    = Govetty_Data_Store::get_pet_bookings( $booking_key );
		if ( is_wp_error( $bookings ) ) {
			return $bookings;
		}
		foreach ( $pets as &$pet ) {
			$pet_id = absint( $pet['id'] ?? $pet['pet_id'] ?? 0 );
			if ( isset( $bookings[ $pet_id ] ) ) {
				$booking                       = $bookings[ $pet_id ];
				$pet['appointment_date']       = $booking['appointment_date'];
				$pet['appointment_time_start'] = $booking['time_start'];
				$pet['appointment_time_end']   = $booking['time_end'];
				$pet['is_booked']               = (bool) $booking['is_active'];
			} else {
				$pet['is_booked'] = false;
			}
		}
		unset( $pet );

		// Phone isn't in /info/user's response at all (see
		// Govetty_Data_Store's docblock) -- it's only available locally, via
		// the transient otp_verify() stashed at login. If that's expired or
		// missing for any reason, degrade to an empty payment history
		// rather than failing the whole dashboard over it.
		$meta     = get_transient( 'govetty_token_meta_' . md5( $token ) ) ?: array();
		$phone    = (string) ( $meta['phone'] ?? '' );
		$payments = array();

		if ( $phone ) {
			foreach ( Govetty_Data_Store::get_events_for_phone( $phone ) as $row ) {
				// Only public-safe, customer-facing fields -- never expose
				// is_mock or the internal row id.
				$payments[] = array(
					'pet_name'    => $row['pet_name'],
					'plan_key'    => $row['plan_key'],
					'price_cents' => null !== $row['price_cents'] ? (int) $row['price_cents'] : null,
					'status'      => $row['status'],
					'created_at'  => $row['created_at'],
				);
			}
		}

		// Surface the latest phone-change request (if any) so the Personal
		// Area can show "pending admin approval" / "declined" next to the
		// Edit control instead of just silently accepting another submit.
		$phone_request = $phone ? Govetty_Data_Store::get_latest_phone_change_request( $phone ) : null;

		return new WP_REST_Response(
			array(
				'status'           => 'ok',
				'customer'         => array(
					'first_name' => $customer['first_name'] ?? '',
					'last_name'  => $customer['last_name'] ?? '',
					'phone'      => $phone,
				),
				'pets'             => $pets,
				'payments'         => $payments,
				'booking_timezone' => wp_timezone_string(),
				'phone_request'    => $phone_request ? array(
					'requested_phone' => $phone_request['requested_phone'],
					'status'          => $phone_request['status'],
					'requested_at'    => $phone_request['requested_at'],
				) : null,
			),
			200
		);
	}

	/**
	 * Customer submits a request to change their registered phone number.
	 * This does NOT change anything the customer can log in with -- it only
	 * files a pending row for a web admin to review (see
	 * Govetty_Admin_Phone_Requests and the caveat in
	 * Govetty_Data_Store's docblock about why this can't be immediate).
	 */
	public static function phone_change_request( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}

		$meta          = get_transient( 'govetty_token_meta_' . md5( $token ) ) ?: array();
		$current_phone = (string) ( $meta['phone'] ?? '' );
		if ( ! $current_phone ) {
			// Can happen if the meta transient expired (see customer_dashboard's
			// comment) -- there's no other local record of which phone this
			// session belongs to, so there's nothing to attach the request to.
			return new WP_REST_Response(
				array( 'status' => 'error', 'message' => 'session_phone_unknown' ),
				409
			);
		}

		$requested_phone = sanitize_text_field( (string) $request->get_param( 'requested_phone' ) );
		$requested_phone = preg_replace( '/[^0-9+]/', '', $requested_phone );
		if ( strlen( $requested_phone ) < 7 ) {
			return new WP_REST_Response(
				array( 'status' => 'error', 'message' => 'invalid_phone' ),
				400
			);
		}
		if ( $requested_phone === $current_phone ) {
			return new WP_REST_Response(
				array( 'status' => 'error', 'message' => 'same_as_current' ),
				400
			);
		}

		$customer_name = trim( ( $meta['first_name'] ?? '' ) . ' ' . ( $meta['last_name'] ?? '' ) );
		Govetty_Data_Store::create_phone_change_request( $current_phone, $requested_phone, $customer_name );

		Govetty_Logger::log(
			'phone_change_requested',
			array(
				'current_phone'   => $current_phone,
				'requested_phone' => $requested_phone,
				'customer_name'   => $customer_name,
			)
		);

		return new WP_REST_Response(
			array(
				'status'  => 'ok',
				'request' => array(
					'requested_phone' => $requested_phone,
					'status'          => 'pending',
				),
			),
			200
		);
	}

	public static function info_breeds( WP_REST_Request $request ) {
		$result = self::api_request( 'GET', '/info/breeds' );

		return self::passthrough( $result );
	}

	public static function address_validate( WP_REST_Request $request ) {
		$address = sanitize_text_field( (string) $request->get_param( 'address' ) );
		$result  = self::api_request( 'POST', '/address/validate', array( 'address' => $address ) );
		return self::passthrough( $result );
	}

	/**
	 * Address autocomplete (see Govetty_Places) -- served by this plugin, not
	 * the CPP API, which has no autocomplete endpoint.
	 */
	public static function address_suggest( WP_REST_Request $request ) {
		$result = Govetty_Places::suggest(
			sanitize_text_field( (string) $request->get_param( 'input' ) ),
			sanitize_text_field( (string) $request->get_param( 'session' ) )
		);
		return is_wp_error( $result ) ? self::places_error( $result ) : new WP_REST_Response( $result, 200 );
	}

	public static function address_place( WP_REST_Request $request ) {
		$result = Govetty_Places::details(
			sanitize_text_field( (string) $request->get_param( 'place_id' ) ),
			sanitize_text_field( (string) $request->get_param( 'session' ) )
		);
		return is_wp_error( $result ) ? self::places_error( $result ) : new WP_REST_Response( $result, 200 );
	}

	private static function places_error( WP_Error $error ) {
		$data = $error->get_error_data();
		return new WP_REST_Response(
			array(
				'status'  => 'error',
				'message' => $error->get_error_message(),
			),
			$data['status'] ?? 502
		);
	}

	// ---------------------------------------------------------------------
	// Billing
	// ---------------------------------------------------------------------

	public static function billing_get_plans( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}
		$pet_id = absint( $request->get_param( 'pet_id' ) );

		// Plan keys include single_call, single_pet_monthly,
		// single_pet_yearly, multi_pet_monthly, and multi_pet_yearly.
		// Pricing and proration are computed server-side; pass all returned
		// plan fields through so the client can distinguish today's charge
		// from the yearly renewal price.
		$result = self::api_request(
			'GET',
			'/billing/getPlans',
			array(
				'customer_token' => $token,
				'pet_id'         => $pet_id,
			)
		);
		return self::passthrough( $result );
	}

	public static function billing_checkout( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}
		$payload  = (array) $request->get_json_params();
		$plan_key = sanitize_text_field( (string) ( $payload['plan_key'] ?? '' ) );
		$pet_ids  = array_map( 'absint', (array) ( $payload['pet_ids'] ?? array() ) );
		$pet_id   = $pet_ids[0] ?? 0;

		// checkout_ref correlates this session with the confirm-return call
		// the frontend makes when the browser lands back on success_url /
		// cancel_url -- see billing_confirm_return() below.
		$checkout_ref = wp_generate_password( 24, false, false );
		$success_url  = add_query_arg(
			array(
				'govetty_step' => 'payment-success',
				'checkout_ref' => $checkout_ref,
			),
			self::booking_page_url()
		);
		$cancel_url = add_query_arg(
			array(
				'govetty_step' => 'payment-cancelled',
				'checkout_ref' => $checkout_ref,
			),
			self::booking_page_url()
		);

		// NOTE: the client has asked us to send the exact staging and
		// production domains for their Stripe redirect allow-list. Confirm
		// booking_page_url() below resolves to the real domain in each
		// environment (it defaults to home_url('/talk-to-a-vet/'), filterable
		// via `govetty_booking_page_path`) and pass those two domains back
		// to the backend team -- until they're allow-listed,
		// createCheckoutSession will fail with invalid_success_url /
		// invalid_cancel_url regardless of anything else being correct.
		$result = self::api_request(
			'POST',
			'/billing/createCheckoutSession',
			array(
				'customer_token' => $token,
				'plan_key'       => $plan_key,
				'pet_ids'        => $pet_ids,
				'success_url'    => $success_url,
				'cancel_url'     => $cancel_url,
			)
		);

		if ( 200 === $result['code'] && ! empty( $result['body']['checkout_url'] ) ) {
			self::log_checkout_started( $token, $checkout_ref, $plan_key, $pet_id );
		}

		return self::passthrough( $result );
	}

	/**
	 * Best-effort local logging for the Subscriptions & Revenue admin page.
	 * Never blocks or fails the actual checkout -- if any lookup here comes
	 * back empty, the event is still logged with whatever's known.
	 */
	private static function log_checkout_started( $token, $checkout_ref, $plan_key, $pet_id ) {
		$meta     = get_transient( 'govetty_token_meta_' . md5( $token ) ) ?: array();
		$phone    = $meta['phone'] ?? '';
		$name     = trim( ( $meta['first_name'] ?? '' ) . ' ' . ( $meta['last_name'] ?? '' ) );
		$pet_name = '';
		foreach ( (array) ( $meta['pets'] ?? array() ) as $pet ) {
			if ( (int) ( $pet['id'] ?? 0 ) === $pet_id ) {
				$pet_name = $pet['name'] ?? '';
				break;
			}
		}

		// Re-fetch the plan's price ourselves rather than trusting a
		// client-supplied value, since this feeds the revenue log --
		// getPlans is cheap and idempotent.
		$price_cents  = null;
		$plans_result = self::api_request( 'GET', '/billing/getPlans', array(
			'customer_token' => $token,
			'pet_id'         => $pet_id,
		) );
		if ( 200 === $plans_result['code'] && ! empty( $plans_result['body']['plans'] ) ) {
			foreach ( $plans_result['body']['plans'] as $plan ) {
				if ( ( $plan['plan_key'] ?? '' ) === $plan_key ) {
					$price_cents = (int) $plan['price'];
					break;
				}
			}
		}

		Govetty_Data_Store::log_checkout_initiated(
			array(
				'checkout_ref'  => $checkout_ref,
				'phone'         => $phone,
				'customer_name' => $name,
				'pet_id'        => $pet_id,
				'pet_name'      => $pet_name,
				'plan_key'      => $plan_key,
				'price_cents'   => $price_cents,
				'is_mock'       => Govetty_Settings::is_mock_mode() ? 1 : 0,
			)
		);

		Govetty_Logger::log(
			'checkout_started',
			array(
				'checkout_ref' => $checkout_ref,
				'phone'        => $phone,
				'pet_name'     => $pet_name,
				'plan_key'     => $plan_key,
				'price_cents'  => $price_cents,
			)
		);
	}

	/**
	 * Pinged once by the frontend when it lands on the booking page via
	 * govetty_step=payment-success/cancelled (see PostPaymentApp.jsx /
	 * ResumePlanSelection.jsx). Only updates the local log's status --
	 * this is NOT payment verification. The client has confirmed there is
	 * currently no webhook or server-side payment check on their end
	 * either, so this remains the only signal available until that's built.
	 */
	public static function billing_confirm_return( WP_REST_Request $request ) {
		$payload = (array) $request->get_json_params();
		$ref     = sanitize_text_field( (string) ( $payload['checkout_ref'] ?? '' ) );
		$outcome = sanitize_text_field( (string) ( $payload['outcome'] ?? '' ) );

		if ( $ref && in_array( $outcome, array( 'success', 'cancelled' ), true ) ) {
			Govetty_Data_Store::mark_checkout_returned( $ref, $outcome );

			// Mock mode has no Stripe webhook to credit a purchase, so a
			// simulated successful payment adds calls to the pet directly.
			if ( 'success' === $outcome && Govetty_Settings::is_mock_mode() ) {
				$event = Govetty_Data_Store::get_checkout_event_by_ref( $ref );
				if ( $event ) {
					Govetty_Mock_Api::grant_balance( Govetty_Customer_Session::get_token(), (int) $event['pet_id'], $event['plan_key'] );
				}
			}
			Govetty_Logger::log( 'checkout_returned', array( 'checkout_ref' => $ref, 'outcome' => $outcome ) );
		}

		return new WP_REST_Response( array( 'status' => 'ok' ), 200 );
	}

	/**
	 * "Change card" from the Personal Area: hands back a Stripe-hosted
	 * payment-method-update session the browser redirects to. Per the
	 * client's spec, the CRM derives its own success/cancel return
	 * addresses from the single return_url we send it (appending
	 * ?card_update=success&session_id=... or ?card_update=canceled), so
	 * unlike billing_checkout() above there's only one URL to build here.
	 *
	 * personal_area_page_url() is the exact address that needs to be on
	 * the Stripe return-domain allow-list, same caveat as
	 * booking_page_url() for checkout -- see that method's note.
	 *
	 * Possible 422s from the CRM: invalid_return_url, no_recurring_subscription
	 * (customer has no monthly/annual plan), no_stripe_customer -- passed
	 * through as-is so the client can show a specific message.
	 */
	public static function billing_change_card( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}

		$result = self::api_request(
			'POST',
			'/billing/createPaymentMethodUpdateSession',
			array(
				'customer_token' => $token,
				'return_url'     => self::personal_area_page_url(),
			)
		);

		if ( 200 === $result['code'] ) {
			Govetty_Logger::log( 'card_update_started', array() );
		}

		return self::passthrough( $result );
	}

	/**
	 * Confirms the outcome of a card-update session with the CRM -- the
	 * client's own note is that card_update/session_id on the return URL
	 * "can be changed by anyone", so the frontend calls this rather than
	 * trusting those query params directly. Mirrors
	 * paymentMethodUpdateStatus's response shape: card_update is one of
	 * completed/processing/open/expired, and payment_due flags an
	 * outstanding renewal still being charged to the new card.
	 */
	public static function billing_card_update_status( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}

		$session_id = sanitize_text_field( (string) $request->get_param( 'session_id' ) );

		$result = self::api_request(
			'GET',
			'/billing/paymentMethodUpdateStatus',
			array(
				'customer_token' => $token,
				'session_id'     => $session_id,
			)
		);

		return self::passthrough( $result );
	}

	// ---------------------------------------------------------------------
	// Slots
	// ---------------------------------------------------------------------

	public static function slot_available( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}
		$pet_count = absint( $request->get_param( 'pet_count' ) );

		$result = self::api_request(
			'GET',
			'/slot/getAvailable',
			array(
				'customer_token' => $token,
				'pet_count'      => $pet_count,
			)
		);
		return self::passthrough( $result );
	}

	public static function slot_reserve( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}
		$payload = (array) $request->get_json_params();

		$pet_id     = absint( $payload['pet_id'] ?? 0 );
		$vet_id     = absint( $payload['vet_id'] ?? 0 );
		$date       = sanitize_text_field( $payload['date'] ?? '' );
		$time_start = sanitize_text_field( $payload['time_start'] ?? '' );
		$time_end   = sanitize_text_field( $payload['time_end'] ?? '' );
		$appointment_date = self::normalize_slot_date( $date );
		if ( ! $pet_id || ! $vet_id || ! $appointment_date || ! $time_start || ! $time_end ) {
			return new WP_Error( 'govetty_invalid_reservation', 'A pet and complete appointment details are required.', array( 'status' => 400 ) );
		}
		$booking_key = self::booking_customer_key( $token );
		$bookings    = Govetty_Data_Store::get_pet_bookings( $booking_key );
		if ( is_wp_error( $bookings ) ) {
			return $bookings;
		}
		if ( ! empty( $bookings[ $pet_id ]['is_active'] ) ) {
			return new WP_REST_Response(
				array( 'status' => 'error', 'message' => 'pet_already_booked' ),
				409
			);
		}

		$result = self::api_request(
			'POST',
			'/slot/reserveSlot',
			array(
				'customer_token' => $token,
				'pet_id'         => $pet_id,
				'vet_id'         => $vet_id,
				'date'           => $date,
				'time_start'     => $time_start,
				'time_end'       => $time_end,
			)
		);
		$slot_id = absint( $result['body']['slot_id'] ?? 0 );
		if ( 200 === $result['code'] && $slot_id && $appointment_date && 'error' !== ( $result['body']['status'] ?? '' ) ) {
			set_transient(
				self::slot_reservation_transient_key( $booking_key, $slot_id ),
				array(
					'customer_key'     => $booking_key,
					'pet_id'           => $pet_id,
					'appointment_date' => $appointment_date,
					'time_start'       => $time_start,
					'time_end'         => $time_end,
				),
				5 * MINUTE_IN_SECONDS
			);
		}
		$meta = get_transient( 'govetty_token_meta_' . md5( $token ) ) ?: array();
		Govetty_Logger::log(
			'slot_reserved',
			array(
				'phone'       => $meta['phone'] ?? null,
				'pet_id'      => $pet_id,
				'vet_id'      => $vet_id,
				'date'        => $date,
				'time_start'  => $time_start,
				'time_end'    => $time_end,
				'slot_id'     => $result['body']['slot_id'] ?? null,
				'status'      => $result['code'],
			)
		);
		return self::passthrough( $result );
	}

	public static function slot_book( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}
		$payload = (array) $request->get_json_params();

		$pet_id  = absint( $payload['pet_id'] ?? 0 );
		$slot_id = absint( $payload['slot_id'] ?? 0 );
		if ( ! $pet_id || ! $slot_id ) {
			return new WP_Error( 'govetty_invalid_booking', 'A pet and reserved slot are required.', array( 'status' => 400 ) );
		}

		$result = self::api_request(
			'POST',
			'/slot/book',
			array(
				'customer_token' => $token,
				'pet_id'         => $pet_id,
				'slot_id'        => $slot_id,
			)
		);
		$booking_key     = self::booking_customer_key( $token );
		$reservation_key = self::slot_reservation_transient_key( $booking_key, $slot_id );
		$reservation     = get_transient( $reservation_key );
		$booking_recorded = false;
		if (
			200 === $result['code'] &&
			'ok' === ( $result['body']['status'] ?? '' ) &&
			! empty( $result['body']['join_url'] ) &&
			is_array( $reservation ) &&
			$booking_key === ( $reservation['customer_key'] ?? '' ) &&
			$pet_id === (int) ( $reservation['pet_id'] ?? 0 )
		) {
			$booking_recorded = Govetty_Data_Store::save_pet_booking(
				$booking_key,
				$pet_id,
				$slot_id,
				$reservation['appointment_date'],
				$reservation['time_start'],
				$reservation['time_end']
			);
			delete_transient( $reservation_key );
		}

		$meta = get_transient( 'govetty_token_meta_' . md5( $token ) ) ?: array();
		Govetty_Logger::log(
			'slot_book',
			array(
				'phone'                => $meta['phone'] ?? null,
				'pet_id'               => $pet_id,
				'slot_id'              => $slot_id,
				'status'               => $result['code'],
				'appointment_recorded' => $booking_recorded,
			)
		);

		return self::passthrough( $result );
	}

	private static function booking_customer_key( $token ) {
		$meta   = get_transient( 'govetty_token_meta_' . md5( $token ) ) ?: array();
		$digits = preg_replace( '/\D+/', '', (string) ( $meta['phone'] ?? '' ) );
		$identity = $digits ? 'phone:' . $digits : 'token:' . (string) $token;
		return hash( 'sha256', $identity );
	}

	private static function slot_reservation_transient_key( $customer_key, $slot_id ) {
		return 'govetty_slot_reservation_' . hash( 'sha256', $customer_key . ':' . absint( $slot_id ) );
	}

	private static function normalize_slot_date( $date ) {
		$date_object = DateTime::createFromFormat( '!d-m-Y', $date );
		$errors      = DateTime::getLastErrors();
		if (
			! $date_object ||
			( is_array( $errors ) && ( $errors['warning_count'] || $errors['error_count'] ) ) ||
			$date_object->format( 'd-m-Y' ) !== $date
		) {
			return null;
		}
		return $date_object->format( 'Y-m-d' );
	}

	// ---------------------------------------------------------------------
	// Pets
	// ---------------------------------------------------------------------

	public static function attach_pet( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}
		$payload                   = (array) $request->get_json_params();
		$payload['customer_token'] = $token;

		$result = self::api_request( 'POST', '/customer/attachPet', $payload );
		return self::passthrough( $result );
	}

	public static function detach_pet( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}
		$pet_id = absint( $request->get_param( 'pet_id' ) );

		$result = self::api_request(
			'POST',
			'/customer/detachPet',
			array(
				'customer_token' => $token,
				'pet_id'         => $pet_id,
			)
		);
		return self::passthrough( $result );
	}

	public static function conference_token( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}
		$pet_id = absint( $request->get_param( 'pet_id' ) );

		$result = self::api_request(
			'GET',
			'/getConferenceTokenAmount',
			array(
				'customer_token' => $token,
				'petId'          => $pet_id,
			)
		);
		return self::passthrough( $result );
	}

	// ---------------------------------------------------------------------
	// Image upload
	// ---------------------------------------------------------------------

	public static function image_upload( WP_REST_Request $request ) {
		$files = $request->get_file_params();
		if ( empty( $files['image']['tmp_name'] ) ) {
			return new WP_Error( 'govetty_no_file', 'No image file received.', array( 'status' => 422 ) );
		}

		$file   = $files['image'];
		$result = self::api_upload_image( $file['tmp_name'], $file['name'], $file['type'] );

		return self::passthrough( $result );
	}

	/**
	 * Streams one of the logged-in customer's own pet photos. The CPP API's
	 * GET /image/{id} needs the server-side token, so the browser can't load
	 * it directly -- the Personal Area fetches this route (with the REST
	 * nonce) and shows the result as a blob URL.
	 *
	 * Only image ids that appear on the caller's own pets (per /info/user)
	 * are served, so ids can't be enumerated across customers.
	 */
	public static function image_get( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}

		$image_id = absint( $request['image_id'] );
		$user     = self::api_request( 'GET', '/info/user', array( 'customer_token' => $token ) );
		$owns     = false;
		if ( 200 === $user['code'] && ! empty( $user['body']['pets'] ) ) {
			foreach ( $user['body']['pets'] as $pet ) {
				if ( (int) ( $pet['image_id'] ?? 0 ) === $image_id && $image_id > 0 ) {
					$owns = true;
					break;
				}
			}
		}
		if ( ! $owns || Govetty_Settings::is_mock_mode() ) {
			return new WP_REST_Response( array( 'status' => 'error', 'message' => 'image_not_found' ), 404 );
		}

		$image = Govetty_Api_Client::fetch_binary( '/image/' . $image_id );
		if ( 200 !== $image['code'] || 0 !== stripos( $image['content_type'], 'image/' ) ) {
			return new WP_REST_Response( array( 'status' => 'error', 'message' => 'image_not_found' ), 404 );
		}

		status_header( 200 );
		header( 'Content-Type: ' . $image['content_type'] );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, max-age=3600' );
		echo $image['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw image bytes.
		exit;
	}

	/**
	 * Assigns a previously uploaded image to a pet -- used by the Personal
	 * Area's one-time upload flow (Registration's own optional upload goes
	 * straight into /register instead, since it already has an image_id
	 * to attach at creation time).
	 */
	public static function image_assign( WP_REST_Request $request ) {
		$token = Govetty_Customer_Session::get_token();
		if ( ! $token ) {
			return self::unauthenticated();
		}
		$payload = (array) $request->get_json_params();

		// Ownership check: /image PATCH on the CPP API doesn't take a
		// customer_token itself (see doc §3.10), so make sure the pet_id
		// belongs to the calling customer before forwarding, rather than
		// relying on the upstream API to enforce it.
		$pet_id   = absint( $payload['pet_id'] ?? 0 );
		$owned    = self::api_request( 'GET', '/info/user', array( 'customer_token' => $token ) );
		$owns_pet = false;
		if ( 200 === $owned['code'] && ! empty( $owned['body']['pets'] ) ) {
			foreach ( $owned['body']['pets'] as $pet ) {
				if ( (int) $pet['id'] === $pet_id ) {
					$owns_pet = true;
					break;
				}
			}
		}
		if ( ! $owns_pet ) {
			return new WP_REST_Response( array( 'status' => 'error', 'message' => 'pet_not_found' ), 422 );
		}

		$result = self::api_request(
			'PATCH',
			'/image',
			array(
				'image_id' => absint( $payload['image_id'] ?? 0 ),
				'pet_id'   => $pet_id,
			)
		);
		return self::passthrough( $result );
	}

	// ---------------------------------------------------------------------
	// Helpers
	// ---------------------------------------------------------------------

	/**
	 * Every route goes through here instead of calling Govetty_Api_Client
	 * directly, so mock mode (Settings > GoVetty Booking) is a single
	 * branch point rather than a check duplicated in every handler.
	 */
	private static function api_request( $method, $path, $params = array() ) {
		$mock   = Govetty_Settings::is_mock_mode();
		$result = $mock
			? Govetty_Mock_Api::request( $method, $path, $params )
			: Govetty_Api_Client::request( $method, $path, $params );

		self::log_api_exchange( $method, $path, $params, $result, $mock );

		return $result;
	}

	/**
	 * One API_EXCHANGE line per upstream call: method, path, HTTP status,
	 * the request params sent and the response received. Secrets are masked
	 * (see redact()) and long bodies truncated, so the log stays readable
	 * and never holds a customer token, OTP code or the ApiUser token.
	 */
	private static function log_api_exchange( $method, $path, $params, $result, $mock ) {
		if ( ! Govetty_Settings::is_logging_enabled() ) {
			return;
		}

		// The breed list is large, static reference data -- not worth a line
		// in the transaction log on every registration-form load.
		if ( '/info/breeds' === '/' . ltrim( $path, '/' ) ) {
			return;
		}

		$response = null !== ( $result['body'] ?? null ) ? self::redact( $result['body'] ) : (string) ( $result['raw'] ?? '' );
		$response = is_string( $response ) ? $response : wp_json_encode( $response );
		$customer    = $result['body']['customer'] ?? array();
		$customer_id = is_array( $customer )
			? ( $customer['customer_id'] ?? ( $customer['id'] ?? ( $result['body']['customer_id'] ?? null ) ) )
			: ( $result['body']['customer_id'] ?? null );

		Govetty_Logger::log(
			'api_exchange',
			array(
				'method'   => strtoupper( $method ),
				'path'     => '/' . ltrim( $path, '/' ),
				'mock'     => $mock,
				'status'   => $result['code'] ?? null,
				'is_error' => (int) ( $result['code'] ?? 0 ) >= 400,
				'api_customer_id' => $customer_id,
				'request'  => self::redact( $params ),
				'response' => mb_substr( (string) $response, 0, 2000 ),
			)
		);
	}

	/**
	 * Recursively masks secret-bearing keys. `code` is the OTP; the token
	 * keys are the per-customer session token (rotates on every verify).
	 */
	private static function redact( $data, $parent_key = '' ) {
		if ( is_string( $data ) ) {
			$decoded = json_decode( $data, true );
			return is_array( $decoded ) ? self::redact( $decoded ) : '[non_json_response]';
		}
		if ( ! is_array( $data ) ) {
			return $data;
		}
		$secret_keys = array(
			'address',
			'address_line_1',
			'address_line_2',
			'api_token',
			'birth_date',
			'chip',
			'city',
			'code',
			'contact_phone',
			'customer_name',
			'customer_token',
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
			if ( in_array( $key_name, $secret_keys, true ) || 'customer_id' === $key_name || ( 'customer' === $parent_key && 'id' === $key_name ) ) {
				$data[ $key ] = '[redacted]';
			} elseif ( is_array( $value ) ) {
				$data[ $key ] = self::redact( $value, $key_name );
			}
		}
		return $data;
	}

	private static function api_upload_image( $tmp_file_path, $original_name, $mime_type ) {
		if ( Govetty_Settings::is_mock_mode() ) {
			return Govetty_Mock_Api::upload_image( $tmp_file_path, $original_name, $mime_type );
		}
		return Govetty_Api_Client::upload_image( $tmp_file_path, $original_name, $mime_type );
	}

	/**
	 * URL of the page carrying the [govetty_booking] shortcode. Defaults to
	 * /talk-to-a-vet/ (the site's real page -- corrected from an earlier
	 * /book-a-vet/ guess that never matched an actual page and sent the
	 * header's "Log in" link to a dead URL) -- override with the
	 * govetty_booking_page_path filter if the shortcode ever moves to a
	 * different slug. This is also the exact URL that needs to go on the
	 * Stripe success/cancel domain allow-list (see billing_checkout()).
	 */
	public static function booking_page_url() {
		$path = apply_filters( 'govetty_booking_page_path', '/talk-to-a-vet/' );
		return home_url( $path );
	}

	/**
	 * URL of the page carrying the [govetty_personal_area] shortcode --
	 * same pattern as booking_page_url() above. Defaults to
	 * /personal-area/; override with the govetty_personal_area_page_path
	 * filter, or create the page at that slug. This is where the
	 * [govetty_login] popup's "Account" item links to -- if no page exists
	 * at this path yet, create one with [govetty_personal_area] as its
	 * content before that link goes live.
	 */
	public static function personal_area_page_url() {
		$path = apply_filters( 'govetty_personal_area_page_path', '/personal-area/' );
		return home_url( $path );
	}

	private static function passthrough( $result ) {
		$body = null !== $result['body']
			? $result['body']
			: array(
				'status'  => 'error',
				'message' => 'invalid_upstream_response',
			);

		return new WP_REST_Response( $body, $result['code'] ?: 502 );
	}

	private static function unauthenticated() {
		return new WP_REST_Response(
			array(
				'status'  => 'error',
				'message' => 'not_logged_in',
			),
			401
		);
	}

	/**
	 * Resolve the real visitor IP for OTP rate limiting, accounting for a
	 * reverse proxy/CDN in front of WordPress. Confirm which header your
	 * host/CDN actually sets (e.g. Cloudflare uses CF-Connecting-IP) before
	 * relying on this in production -- an unverified X-Forwarded-For can be
	 * spoofed by the client.
	 *
	 * NOTE: every request this plugin proxies shares this one WordPress
	 * server's outbound IP as far as the CPP API's own rate limiter is
	 * concerned (20 req/hr/IP on /otp/start per the doc) -- this function
	 * only affects what user_ip we report to the API, it doesn't change
	 * that shared-IP exposure. Worth flagging to the backend team before
	 * production traffic makes that limit a real problem.
	 */
	private static function get_client_ip( WP_REST_Request $request ) {
		$candidate_headers = array( 'CF-Connecting-IP', 'X-Forwarded-For' );

		foreach ( $candidate_headers as $header ) {
			$value = $request->get_header( $header );
			if ( $value ) {
				$parts = explode( ',', $value );
				return trim( $parts[0] );
			}
		}

		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
	}
}
