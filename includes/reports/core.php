<?php
/**
 * Reports: options, database tables, aggregate counters, privacy tools and housekeeping.
 *
 * Two tables:
 * - lr_registrations: one row per workshop registration (personal data; anonymised after a retention period).
 * - lr_daily_stats: daily totals per post and metric (no personal data).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/pure.php';

define( 'LEARNING_RESOURCES_REPORTS_DB', '1' );

function learning_resources_reports_defaults() {
	return array(
		'tracking'       => 0,   // Cookie-free view counts and learning-path progress. Off until a site owner turns it on.
		'retention_days' => 180, // Remove registrants' names and emails this many days after the workshop.
		'notify_admin'   => 1,   // Email the site admin about new registrations.
	);
}

function learning_resources_reports_options() {
	$saved = get_option( 'learning_resources_reports', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), learning_resources_reports_defaults() );
}

function learning_resources_reports_tracking_enabled() {
	$options = learning_resources_reports_options();
	return (bool) apply_filters( 'learning_resources_reports_tracking_enabled', ! empty( $options['tracking'] ) );
}

function learning_resources_reports_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . ( 'stats' === $name ? 'lr_daily_stats' : 'lr_registrations' );
}

function learning_resources_reports_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset       = $wpdb->get_charset_collate();
	$registrations = learning_resources_reports_table( 'registrations' );
	$stats         = learning_resources_reports_table( 'stats' );

	dbDelta( "CREATE TABLE {$registrations} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		workshop_id bigint(20) unsigned NOT NULL,
		name varchar(190) NOT NULL DEFAULT '',
		email varchar(190) NOT NULL DEFAULT '',
		status varchar(20) NOT NULL DEFAULT 'registered',
		attended tinyint(1) NOT NULL DEFAULT 0,
		source varchar(100) NOT NULL DEFAULT '',
		token varchar(64) NOT NULL DEFAULT '',
		created_at datetime NOT NULL,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY workshop_status (workshop_id,status),
		KEY email (email),
		KEY token (token)
	) {$charset};" );

	dbDelta( "CREATE TABLE {$stats} (
		day date NOT NULL,
		post_id bigint(20) unsigned NOT NULL,
		metric varchar(32) NOT NULL,
		total int(10) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (day,post_id,metric),
		KEY post_metric (post_id,metric)
	) {$charset};" );

	update_option( 'learning_resources_reports_db', LEARNING_RESOURCES_REPORTS_DB );
}

/** Create or upgrade the tables after an update (the activation hook does not run on updates). */
function learning_resources_reports_maybe_install() {
	if ( LEARNING_RESOURCES_REPORTS_DB !== get_option( 'learning_resources_reports_db' ) ) {
		learning_resources_reports_install();
	}
	if ( ! wp_next_scheduled( 'learning_resources_reports_housekeeping' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'learning_resources_reports_housekeeping' );
	}
}
add_action( 'init', 'learning_resources_reports_maybe_install', 5 );

/** Add one to a daily counter. */
function learning_resources_reports_bump( $post_id, $metric, $day = '' ) {
	global $wpdb;
	$table = learning_resources_reports_table( 'stats' );
	$day   = $day ? $day : current_time( 'Y-m-d' );
	$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (day, post_id, metric, total) VALUES (%s, %d, %s, 1) ON DUPLICATE KEY UPDATE total = total + 1", $day, (int) $post_id, $metric ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

function learning_resources_reports_since( $days ) {
	return wp_date( 'Y-m-d', time() - ( (int) $days - 1 ) * DAY_IN_SECONDS );
}

/** Totals per post for a metric over the last $days days: [ post_id => total ]. */
function learning_resources_reports_totals( $metric, $days ) {
	global $wpdb;
	$table = learning_resources_reports_table( 'stats' );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, SUM(total) AS total FROM {$table} WHERE metric = %s AND day >= %s GROUP BY post_id", $metric, learning_resources_reports_since( $days ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$out   = array();
	foreach ( (array) $rows as $row ) {
		$out[ (int) $row['post_id'] ] = (int) $row['total'];
	}
	return $out;
}

/** Daily totals for a metric across all posts: [ Y-m-d => total ], with every day present. */
function learning_resources_reports_daily( $metric, $days ) {
	global $wpdb;
	$table = learning_resources_reports_table( 'stats' );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT day, SUM(total) AS total FROM {$table} WHERE metric = %s AND day >= %s GROUP BY day", $metric, learning_resources_reports_since( $days ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$out   = array();
	for ( $i = (int) $days - 1; $i >= 0; $i-- ) {
		$out[ wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = 0;
	}
	foreach ( (array) $rows as $row ) {
		if ( isset( $out[ $row['day'] ] ) ) {
			$out[ $row['day'] ] = (int) $row['total'];
		}
	}
	return $out;
}

/**
 * Daily housekeeping:
 * - remove names and emails from registrations for workshops that started more than the retention period ago
 *   (status and attendance are kept, so reports still add up);
 * - delete daily counters older than 400 days.
 */
function learning_resources_reports_housekeeping() {
	global $wpdb;
	$options   = learning_resources_reports_options();
	$retention = max( 1, (int) $options['retention_days'] );
	$cutoff    = wp_date( 'Y-m-d\TH:i', time() - $retention * DAY_IN_SECONDS );
	$table     = learning_resources_reports_table( 'registrations' );

	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'workshop_start' AND meta_value <> '' AND meta_value < %s", $cutoff ) );
	if ( $ids ) {
		$ids = implode( ',', array_map( 'absint', $ids ) );
		$wpdb->query( "UPDATE {$table} SET name = '', email = '', token = '' WHERE email <> '' AND workshop_id IN ({$ids})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	$stats = learning_resources_reports_table( 'stats' );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$stats} WHERE day < %s", wp_date( 'Y-m-d', time() - 400 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}
add_action( 'learning_resources_reports_housekeeping', 'learning_resources_reports_housekeeping' );

/* ------------------------------------------------------------------ Privacy tools (Tools > Export / Erase Personal Data) */

function learning_resources_reports_register_exporter( $exporters ) {
	$exporters['learning-resources-registrations'] = array(
		'exporter_friendly_name' => __( 'Workshop registrations', 'learning-resources' ),
		'callback'               => 'learning_resources_reports_privacy_export',
	);
	return $exporters;
}
add_filter( 'wp_privacy_personal_data_exporters', 'learning_resources_reports_register_exporter' );

function learning_resources_reports_privacy_export( $email, $page = 1 ) {
	global $wpdb;
	$table = learning_resources_reports_table( 'registrations' );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s ORDER BY id ASC", $email ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$items = array();
	foreach ( (array) $rows as $row ) {
		$items[] = array(
			'group_id'    => 'learning-resources-registrations',
			'group_label' => __( 'Workshop registrations', 'learning-resources' ),
			'item_id'     => 'lr-registration-' . (int) $row['id'],
			'data'        => array(
				array( 'name' => __( 'Workshop', 'learning-resources' ), 'value' => get_the_title( (int) $row['workshop_id'] ) ),
				array( 'name' => __( 'Name', 'learning-resources' ), 'value' => $row['name'] ),
				array( 'name' => __( 'Email', 'learning-resources' ), 'value' => $row['email'] ),
				array( 'name' => __( 'Status', 'learning-resources' ), 'value' => $row['status'] ),
				array( 'name' => __( 'Attended', 'learning-resources' ), 'value' => $row['attended'] ? __( 'Yes', 'learning-resources' ) : __( 'No', 'learning-resources' ) ),
				array( 'name' => __( 'Registered', 'learning-resources' ), 'value' => get_date_from_gmt( $row['created_at'] ) ),
			),
		);
	}
	return array( 'data' => $items, 'done' => true );
}

function learning_resources_reports_register_eraser( $erasers ) {
	$erasers['learning-resources-registrations'] = array(
		'eraser_friendly_name' => __( 'Workshop registrations', 'learning-resources' ),
		'callback'             => 'learning_resources_reports_privacy_erase',
	);
	return $erasers;
}
add_filter( 'wp_privacy_personal_data_erasers', 'learning_resources_reports_register_eraser' );

function learning_resources_reports_privacy_erase( $email, $page = 1 ) {
	global $wpdb;
	$table   = learning_resources_reports_table( 'registrations' );
	$removed = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET name = '', email = '', token = '' WHERE email = %s", $email ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return array( 'items_removed' => $removed, 'items_retained' => false, 'messages' => array(), 'done' => true );
}

function learning_resources_reports_privacy_policy() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	$days = (int) learning_resources_reports_options()['retention_days'];
	$text = '<p>' . esc_html__( 'When you register for a workshop we store your name, email address, the workshop, whether you attended and the site that linked you here. We use them to manage your place and to email you about the workshop.', 'learning-resources' ) . '</p>'
		. '<p>' . esc_html( sprintf( /* translators: %d: number of days */ __( 'Names and email addresses are removed %d days after the workshop. You can ask for a copy of your data or for it to be erased.', 'learning-resources' ), $days ) ) . '</p>'
		. '<p>' . esc_html__( 'If page statistics are turned on, we count visits to tutorials, workshops and posts. No cookies are set and no personal data or IP addresses are stored; only daily totals are kept. Browsers that send Do Not Track or Global Privacy Control are not counted.', 'learning-resources' ) . '</p>';
	wp_add_privacy_policy_content( __( 'Learning Resources', 'learning-resources' ), wp_kses_post( $text ) );
}
add_action( 'admin_init', 'learning_resources_reports_privacy_policy' );
