<?php
/**
 * Reports: pure helpers with no WordPress dependencies, so they can be tested on their own.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Decide what a new registration becomes.
 *
 * @param int    $seats_total     Capacity. 0 means no limit has been set.
 * @param int    $seats_remaining Seats left.
 * @param string $workshop_status open, waitlist, closed or cancelled.
 * @return string registered, waitlist or closed.
 */
function learning_resources_registration_decision( $seats_total, $seats_remaining, $workshop_status ) {
	if ( in_array( $workshop_status, array( 'closed', 'cancelled' ), true ) ) {
		return 'closed';
	}
	if ( (int) $seats_total <= 0 ) {
		return 'registered';
	}
	return (int) $seats_remaining > 0 ? 'registered' : 'waitlist';
}

/** True for empty user agents and common bots, crawlers, link previews and monitors. */
function learning_resources_reports_is_bot( $user_agent ) {
	$user_agent = trim( (string) $user_agent );
	if ( '' === $user_agent ) {
		return true;
	}
	return (bool) preg_match( '/bot|crawl|spider|slurp|preview|monitor|headless|lighthouse|pingdom|uptime|curl|wget|python-requests|httpclient|facebookexternalhit/i', $user_agent );
}

/**
 * Where a registrant came from: the utm_source if given, otherwise the referring host,
 * "internal" for links from this site, or "direct".
 */
function learning_resources_reports_source( $referrer, $utm_source, $site_host ) {
	$utm = strtolower( preg_replace( '/[^a-z0-9._\-]/i', '', (string) $utm_source ) );
	if ( '' !== $utm ) {
		return substr( $utm, 0, 100 );
	}
	$host = preg_replace( '/^www\./', '', strtolower( (string) parse_url( (string) $referrer, PHP_URL_HOST ) ) );
	if ( '' === $host ) {
		return 'direct';
	}
	if ( preg_replace( '/^www\./', '', strtolower( (string) $site_host ) ) === $host ) {
		return 'internal';
	}
	return substr( $host, 0, 100 );
}

/**
 * Turn ordered path steps into a funnel.
 *
 * Each step is an array with views and continued (people who went on to the next lesson).
 * Adds continue_rate (percent) and left (views minus continued); the last step has neither.
 * The step losing the most people is marked biggest_drop.
 */
function learning_resources_reports_funnel( array $steps ) {
	$out        = array();
	$count      = count( $steps );
	$worst      = -1;
	$worst_left = 0;
	foreach ( array_values( $steps ) as $i => $step ) {
		$views     = max( 0, (int) ( isset( $step['views'] ) ? $step['views'] : 0 ) );
		$continued = $i < $count - 1 ? min( $views, max( 0, (int) ( isset( $step['continued'] ) ? $step['continued'] : 0 ) ) ) : null;
		$step['views']         = $views;
		$step['continued']     = $continued;
		$step['continue_rate'] = ( null === $continued || 0 === $views ) ? null : (int) round( $continued / $views * 100 );
		$step['left']          = null === $continued ? null : $views - $continued;
		$step['biggest_drop']  = false;
		if ( null !== $step['left'] && $step['left'] > $worst_left ) {
			$worst_left = $step['left'];
			$worst      = $i;
		}
		$out[] = $step;
	}
	if ( $worst >= 0 ) {
		$out[ $worst ]['biggest_drop'] = true;
	}
	return $out;
}

/** Report ranges: 7, 30, 90 or 365 days; anything else falls back to 30. */
function learning_resources_reports_range_days( $value ) {
	$days = (int) $value;
	return in_array( $days, array( 7, 30, 90, 365 ), true ) ? $days : 30;
}

/** Whole-number percentage, or null when there is nothing to divide by. */
function learning_resources_reports_rate( $part, $whole ) {
	return (int) $whole > 0 ? (int) round( (int) $part / (int) $whole * 100 ) : null;
}

/** Stop spreadsheet apps treating a CSV cell as a formula. */
function learning_resources_reports_csv_cell( $value ) {
	$value = (string) $value;
	return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
}
