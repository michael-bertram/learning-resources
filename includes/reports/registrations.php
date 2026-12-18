<?php
/**
 * Workshop registration: sign-up, waitlist, cancellation, attendance and emails.
 *
 * Seats come from the existing workshop fields: workshop_seats_total (0 = no limit) and
 * workshop_seats_remaining, which this file keeps up to date. When a workshop fills up its
 * status moves from "open" to "waitlist", and back again when a place frees up.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Whether a workshop is taking registrations: array( bool $open, string $reason ). */
function learning_resources_workshop_registration_state( $workshop_id ) {
	$post = get_post( $workshop_id );
	if ( ! $post || 'workshop' !== $post->post_type || 'publish' !== $post->post_status || post_password_required( $post ) ) {
		return array( false, 'not_found' );
	}
	$start = (string) get_post_meta( $post->ID, 'workshop_start', true );
	if ( $start && $start < wp_date( 'Y-m-d\TH:i' ) ) {
		return array( false, 'past' );
	}
	$status = (string) get_post_meta( $post->ID, 'workshop_status', true );
	if ( in_array( $status, array( 'closed', 'cancelled' ), true ) ) {
		return array( false, $status );
	}
	return array( true, '' );
}

/** What the next registration would become right now: registered, waitlist or closed. */
function learning_resources_workshop_next_registration_status( $workshop_id ) {
	return learning_resources_registration_decision(
		(int) get_post_meta( $workshop_id, 'workshop_seats_total', true ),
		(int) get_post_meta( $workshop_id, 'workshop_seats_remaining', true ),
		(string) get_post_meta( $workshop_id, 'workshop_status', true )
	);
}

function learning_resources_registrations_lock( $workshop_id ) {
	global $wpdb;
	return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', 'lr_workshop_' . (int) $workshop_id ) );
}

function learning_resources_registrations_unlock( $workshop_id ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'lr_workshop_' . (int) $workshop_id ) );
}

function learning_resources_get_registration( $id ) {
	global $wpdb;
	$table = learning_resources_reports_table( 'registrations' );
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/** Registrations for a workshop, oldest first. */
function learning_resources_get_registrations( $workshop_id ) {
	global $wpdb;
	$table = learning_resources_reports_table( 'registrations' );
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE workshop_id = %d ORDER BY FIELD(status, 'registered', 'waitlist', 'cancelled'), id ASC", (int) $workshop_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/** Counts for one workshop: registered, waitlist, cancelled, attended. */
function learning_resources_registration_counts( $workshop_id ) {
	global $wpdb;
	$table = learning_resources_reports_table( 'registrations' );
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(status = 'registered') AS registered, SUM(status = 'waitlist') AS waitlist, SUM(status = 'cancelled') AS cancelled, SUM(status = 'registered' AND attended = 1) AS attended FROM {$table} WHERE workshop_id = %d", (int) $workshop_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$out   = array();
	foreach ( array( 'registered', 'waitlist', 'cancelled', 'attended' ) as $key ) {
		$out[ $key ] = (int) ( isset( $row[ $key ] ) ? $row[ $key ] : 0 );
	}
	return $out;
}

/**
 * Register someone for a workshop.
 *
 * @return array|WP_Error array( 'status' => registered|waitlist, 'id' => int, 'existing' => bool ).
 */
function learning_resources_register_for_workshop( $workshop_id, $name, $email, $source = '' ) {
	global $wpdb;
	$workshop_id = (int) $workshop_id;
	$name        = trim( sanitize_text_field( $name ) );
	$email       = sanitize_email( $email );

	if ( '' === $name || strlen( $name ) > 190 ) {
		return new WP_Error( 'lr_name', __( 'Please enter your name.', 'learning-resources' ), array( 'status' => 400 ) );
	}
	if ( ! is_email( $email ) || strlen( $email ) > 190 ) {
		return new WP_Error( 'lr_email', __( 'Please enter a valid email address.', 'learning-resources' ), array( 'status' => 400 ) );
	}
	list( $open, $reason ) = learning_resources_workshop_registration_state( $workshop_id );
	if ( ! $open ) {
		return new WP_Error( 'lr_closed', 'past' === $reason ? __( 'This workshop has already taken place.', 'learning-resources' ) : __( 'Registration for this workshop is closed.', 'learning-resources' ), array( 'status' => 409 ) );
	}

	if ( ! learning_resources_registrations_lock( $workshop_id ) ) {
		return new WP_Error( 'lr_busy', __( 'Lots of people are registering right now. Please try again.', 'learning-resources' ), array( 'status' => 503 ) );
	}

	$table    = learning_resources_reports_table( 'registrations' );
	$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$table} WHERE workshop_id = %d AND email = %s AND status IN ('registered', 'waitlist') LIMIT 1", $workshop_id, $email ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $existing ) {
		learning_resources_registrations_unlock( $workshop_id );
		return array( 'status' => $existing['status'], 'id' => (int) $existing['id'], 'existing' => true );
	}

	$status = learning_resources_workshop_next_registration_status( $workshop_id );
	if ( 'closed' === $status ) {
		learning_resources_registrations_unlock( $workshop_id );
		return new WP_Error( 'lr_closed', __( 'Registration for this workshop is closed.', 'learning-resources' ), array( 'status' => 409 ) );
	}

	$now = current_time( 'mysql', true );
	$wpdb->insert( $table, array(
		'workshop_id' => $workshop_id,
		'name'        => $name,
		'email'       => $email,
		'status'      => $status,
		'source'      => substr( sanitize_text_field( $source ), 0, 100 ),
		'token'       => wp_generate_password( 32, false, false ),
		'created_at'  => $now,
		'updated_at'  => $now,
	) );
	$id = (int) $wpdb->insert_id;

	if ( 'registered' === $status ) {
		learning_resources_workshop_adjust_seats( $workshop_id, -1 );
	}
	learning_resources_registrations_unlock( $workshop_id );

	if ( ! $id ) {
		return new WP_Error( 'lr_save', __( 'Sorry, we could not save your registration. Please try again.', 'learning-resources' ), array( 'status' => 500 ) );
	}

	$registration = learning_resources_get_registration( $id );
	learning_resources_registration_email( $registration, $status );
	learning_resources_registration_notify_admin( $registration );
	do_action( 'learning_resources_registration_created', $id, $workshop_id, $status );

	return array( 'status' => $status, 'id' => $id, 'existing' => false );
}

/**
 * Change seats_remaining by $delta (when a limit is set) and keep the workshop status in step:
 * open becomes waitlist at zero seats, and waitlist becomes open when a seat frees up.
 */
function learning_resources_workshop_adjust_seats( $workshop_id, $delta ) {
	$total = (int) get_post_meta( $workshop_id, 'workshop_seats_total', true );
	if ( $total <= 0 ) {
		return;
	}
	$remaining = (int) get_post_meta( $workshop_id, 'workshop_seats_remaining', true );
	$remaining = max( 0, min( $total, $remaining + (int) $delta ) );
	update_post_meta( $workshop_id, 'workshop_seats_remaining', $remaining );

	$status = (string) get_post_meta( $workshop_id, 'workshop_status', true );
	if ( 0 === $remaining && 'open' === $status ) {
		update_post_meta( $workshop_id, 'workshop_status', 'waitlist' );
	} elseif ( $remaining > 0 && 'waitlist' === $status ) {
		update_post_meta( $workshop_id, 'workshop_status', 'open' );
	}
}

/**
 * Cancel a registration. If it held a seat, the longest-waiting person on the waitlist gets it
 * (and an email); otherwise the seat goes back to the pool.
 */
function learning_resources_cancel_registration( $id ) {
	global $wpdb;
	$registration = learning_resources_get_registration( $id );
	if ( ! $registration || 'cancelled' === $registration['status'] ) {
		return false;
	}
	$workshop_id = (int) $registration['workshop_id'];
	$table       = learning_resources_reports_table( 'registrations' );
	$now         = current_time( 'mysql', true );

	learning_resources_registrations_lock( $workshop_id );
	$wpdb->update( $table, array( 'status' => 'cancelled', 'updated_at' => $now ), array( 'id' => (int) $id ) );

	$promoted = null;
	if ( 'registered' === $registration['status'] ) {
		$next = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE workshop_id = %d AND status = 'waitlist' ORDER BY id ASC LIMIT 1", $workshop_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		list( $open ) = learning_resources_workshop_registration_state( $workshop_id );
		if ( $next && $open ) {
			$wpdb->update( $table, array( 'status' => 'registered', 'updated_at' => $now ), array( 'id' => (int) $next ) );
			$promoted = learning_resources_get_registration( $next );
		} else {
			learning_resources_workshop_adjust_seats( $workshop_id, 1 );
		}
	}
	learning_resources_registrations_unlock( $workshop_id );

	if ( $promoted ) {
		learning_resources_registration_email( $promoted, 'promoted' );
	}
	do_action( 'learning_resources_registration_cancelled', (int) $id, $workshop_id );
	return true;
}

function learning_resources_set_attendance( $id, $attended ) {
	global $wpdb;
	return false !== $wpdb->update( learning_resources_reports_table( 'registrations' ), array( 'attended' => $attended ? 1 : 0, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $id ) );
}

/* ------------------------------------------------------------------ Emails */

/** The workshop date for emails, in the workshop's own time zone. */
function learning_resources_workshop_when_text( $workshop_id ) {
	$start = (string) get_post_meta( $workshop_id, 'workshop_start', true );
	if ( ! $start ) {
		return '';
	}
	$timezone = (string) get_post_meta( $workshop_id, 'workshop_timezone', true );
	try {
		$zone = $timezone ? new DateTimeZone( $timezone ) : wp_timezone();
		$date = new DateTimeImmutable( $start, $zone );
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $date->getTimestamp(), $zone ) . ( $timezone ? ' (' . $timezone . ')' : '' );
	} catch ( Exception $e ) {
		return $start;
	}
}

function learning_resources_registration_cancel_url( $registration ) {
	return $registration['token'] ? add_query_arg( 'lr_cancel', rawurlencode( $registration['token'] ), home_url( '/' ) ) : '';
}

/** Email the registrant. $type: registered, waitlist or promoted. */
function learning_resources_registration_email( $registration, $type ) {
	if ( ! $registration || ! is_email( $registration['email'] ) ) {
		return;
	}
	$workshop_id = (int) $registration['workshop_id'];
	$title       = wp_strip_all_tags( get_the_title( $workshop_id ) );
	$site        = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

	if ( 'waitlist' === $type ) {
		/* translators: %s: workshop title */
		$subject = sprintf( __( "You're on the waitlist: %s", 'learning-resources' ), $title );
		$intro   = __( "The workshop is full, so we've added you to the waitlist. If a place opens up, it's yours and we'll email you straight away.", 'learning-resources' );
	} elseif ( 'promoted' === $type ) {
		/* translators: %s: workshop title */
		$subject = sprintf( __( 'A place opened up: %s', 'learning-resources' ), $title );
		$intro   = __( "Good news: a place has opened up and you're now registered.", 'learning-resources' );
	} else {
		/* translators: %s: workshop title */
		$subject = sprintf( __( "You're registered: %s", 'learning-resources' ), $title );
		$intro   = __( "Thanks for registering. Here are the details.", 'learning-resources' );
	}

	$lines = array(
		/* translators: %s: registrant name */
		sprintf( __( 'Hi %s,', 'learning-resources' ), $registration['name'] ),
		'',
		$intro,
		'',
		$title,
	);
	$when   = learning_resources_workshop_when_text( $workshop_id );
	$venue  = (string) get_post_meta( $workshop_id, 'workshop_venue', true );
	if ( $when ) {
		$lines[] = __( 'When:', 'learning-resources' ) . ' ' . $when;
	}
	if ( $venue ) {
		$lines[] = __( 'Where:', 'learning-resources' ) . ' ' . $venue;
	}
	$lines[] = get_permalink( $workshop_id );
	$cancel  = learning_resources_registration_cancel_url( $registration );
	if ( $cancel ) {
		$lines[] = '';
		$lines[] = __( "Can't make it? Cancel here so someone else can have your place:", 'learning-resources' );
		$lines[] = $cancel;
	}
	$lines[] = '';
	$lines[] = $site;

	$message = apply_filters( 'learning_resources_registration_email', implode( "\n", $lines ), $registration, $type );
	wp_mail( $registration['email'], $subject, $message );
}

function learning_resources_registration_notify_admin( $registration ) {
	$options = learning_resources_reports_options();
	if ( empty( $options['notify_admin'] ) || ! $registration ) {
		return;
	}
	$workshop_id = (int) $registration['workshop_id'];
	$counts      = learning_resources_registration_counts( $workshop_id );
	/* translators: 1: status, 2: workshop title */
	$subject = sprintf( __( 'New %1$s: %2$s', 'learning-resources' ), 'waitlist' === $registration['status'] ? __( 'waitlist sign-up', 'learning-resources' ) : __( 'registration', 'learning-resources' ), wp_strip_all_tags( get_the_title( $workshop_id ) ) );
	$message = implode( "\n", array(
		$registration['name'] . ' <' . $registration['email'] . '>',
		/* translators: 1: registered count, 2: waitlist count */
		sprintf( __( 'Registered: %1$d. Waitlist: %2$d.', 'learning-resources' ), $counts['registered'], $counts['waitlist'] ),
		admin_url( 'admin.php?page=learning-resources-registrations&workshop=' . $workshop_id ),
	) );
	wp_mail( get_option( 'admin_email' ), $subject, $message );
}

/* ------------------------------------------------------------------ Public endpoints */

/** User-facing message for a registration result. */
function learning_resources_registration_message( $result ) {
	if ( is_wp_error( $result ) ) {
		return $result->get_error_message();
	}
	if ( ! empty( $result['existing'] ) ) {
		return 'waitlist' === $result['status'] ? __( "You're already on the waitlist with this email.", 'learning-resources' ) : __( "You're already registered with this email.", 'learning-resources' );
	}
	return 'waitlist' === $result['status']
		? __( "The workshop is full, so you're on the waitlist. We'll email you if a place opens up.", 'learning-resources' )
		: __( "You're registered. We've emailed you the details.", 'learning-resources' );
}

/** A few attempts per visitor every ten minutes. Keyed on a salted hash; the IP address itself is not stored. */
function learning_resources_registration_rate_limited() {
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'lr_reg_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 20 );
	$hits = (int) get_transient( $key );
	if ( $hits >= (int) apply_filters( 'learning_resources_registration_rate_limit', 5 ) ) {
		return true;
	}
	set_transient( $key, $hits + 1, 10 * MINUTE_IN_SECONDS );
	return false;
}

/** Shared handler for the REST route and the no-JavaScript form post. */
function learning_resources_handle_registration_request( $params ) {
	if ( ! empty( $params['website'] ) ) { // Honeypot: real people never fill this in.
		return array( 'status' => 'registered', 'id' => 0, 'existing' => false );
	}
	if ( empty( $params['consent'] ) ) {
		return new WP_Error( 'lr_consent', __( 'Please agree to us storing your details for this workshop.', 'learning-resources' ), array( 'status' => 400 ) );
	}
	if ( learning_resources_registration_rate_limited() ) {
		return new WP_Error( 'lr_rate', __( 'Too many attempts. Please wait a few minutes and try again.', 'learning-resources' ), array( 'status' => 429 ) );
	}
	$source = learning_resources_reports_source(
		isset( $params['ref'] ) ? (string) $params['ref'] : '',
		isset( $params['utm'] ) ? (string) $params['utm'] : '',
		(string) wp_parse_url( home_url(), PHP_URL_HOST )
	);
	return learning_resources_register_for_workshop(
		isset( $params['workshop'] ) ? (int) $params['workshop'] : 0,
		isset( $params['name'] ) ? (string) $params['name'] : '',
		isset( $params['email'] ) ? (string) $params['email'] : '',
		$source
	);
}

function learning_resources_registration_rest_routes() {
	register_rest_route( 'learning-resources/v1', '/workshops/(?P<workshop>\d+)/registrations', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true', // Public sign-up; guarded by validation, a honeypot and rate limiting.
		'args'                => array(
			'workshop' => array( 'type' => 'integer', 'required' => true ),
			'name'     => array( 'type' => 'string', 'required' => true ),
			'email'    => array( 'type' => 'string', 'required' => true ),
			'consent'  => array( 'type' => 'boolean', 'default' => false ),
			'ref'      => array( 'type' => 'string', 'default' => '' ),
			'utm'      => array( 'type' => 'string', 'default' => '' ),
			'website'  => array( 'type' => 'string', 'default' => '' ),
		),
		'callback'            => function ( WP_REST_Request $request ) {
			$result = learning_resources_handle_registration_request( $request->get_params() );
			if ( is_wp_error( $result ) ) {
				$data = $result->get_error_data();
				return new WP_REST_Response( array( 'ok' => false, 'message' => $result->get_error_message() ), isset( $data['status'] ) ? (int) $data['status'] : 400 );
			}
			return new WP_REST_Response( array( 'ok' => true, 'status' => $result['status'], 'message' => learning_resources_registration_message( $result ) ), 200 );
		},
	) );
}
add_action( 'rest_api_init', 'learning_resources_registration_rest_routes' );

/** Fallback when JavaScript is off: the form posts here and is sent back to the workshop with a result code. */
function learning_resources_registration_form_post() {
	$params   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public form on cached pages; see the REST route.
	$result   = learning_resources_handle_registration_request( is_array( $params ) ? $params : array() );
	$workshop = isset( $params['workshop'] ) ? (int) $params['workshop'] : 0;
	$code     = is_wp_error( $result ) ? $result->get_error_code() : ( ! empty( $result['existing'] ) ? 'existing_' . $result['status'] : $result['status'] );
	$target   = $workshop ? get_permalink( $workshop ) : home_url( '/' );
	wp_safe_redirect( add_query_arg( 'lr_reg', rawurlencode( $code ), $target ) . '#register' );
	exit;
}
add_action( 'admin_post_nopriv_learning_resources_register', 'learning_resources_registration_form_post' );
add_action( 'admin_post_learning_resources_register', 'learning_resources_registration_form_post' );

/**
 * Cancel links from emails. Showing the link opens a confirmation page; only the button cancels,
 * so link scanners in mail systems cannot cancel by visiting the URL.
 */
function learning_resources_registration_cancel_page() {
	if ( empty( $_GET['lr_cancel'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	global $wpdb;
	$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['lr_cancel'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$table = learning_resources_reports_table( 'registrations' );
	$row   = $token ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token = %s LIMIT 1", $token ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	nocache_headers();

	if ( ! $row || 'cancelled' === $row['status'] ) {
		wp_die( esc_html__( 'This registration has already been cancelled, or the link has expired.', 'learning-resources' ), esc_html__( 'Registration', 'learning-resources' ), array( 'response' => 200, 'link_url' => home_url( '/' ), 'link_text' => __( 'Go to the home page', 'learning-resources' ) ) );
	}
	$title = get_the_title( (int) $row['workshop_id'] );
	if ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) && isset( $_POST['lr_confirm_cancel'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the secret token in the URL is the proof of ownership.
		learning_resources_cancel_registration( (int) $row['id'] );
		/* translators: %s: workshop title */
		wp_die( esc_html( sprintf( __( 'Your place at %s has been cancelled. Thanks for letting us know.', 'learning-resources' ), $title ) ), esc_html__( 'Registration cancelled', 'learning-resources' ), array( 'response' => 200, 'link_url' => get_permalink( (int) $row['workshop_id'] ), 'link_text' => __( 'Back to the workshop', 'learning-resources' ) ) );
	}
	$html  = '<h1>' . esc_html__( 'Cancel your registration?', 'learning-resources' ) . '</h1>';
	/* translators: 1: name, 2: workshop title */
	$html .= '<p>' . esc_html( sprintf( __( '%1$s, this will cancel your place at %2$s.', 'learning-resources' ), $row['name'], $title ) ) . '</p>';
	$html .= '<form method="post"><input type="hidden" name="lr_confirm_cancel" value="1"><p><button type="submit" class="button">' . esc_html__( 'Yes, cancel my place', 'learning-resources' ) . '</button></p></form>';
	wp_die( $html, esc_html__( 'Cancel registration', 'learning-resources' ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
}
add_action( 'template_redirect', 'learning_resources_registration_cancel_page', 1 );
