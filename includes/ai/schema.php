<?php
/**
 * schema.org JSON-LD for tutorials, workshops and (when no SEO plugin is active) posts.
 *
 * Tutorials become LearningResource + HowTo, workshops become Event, posts become BlogPosting.
 * Filter the result with `learning_resources_schema`.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** True when a common SEO plugin is active; it already outputs Article and BlogPosting data. */
function learning_resources_seo_plugin_active() {
	return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' )
		|| defined( 'SEOPRESS_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' );
}

/** Removes empty values so the output stays compact. */
function learning_resources_schema_prune( $data ) {
	if ( ! is_array( $data ) ) {
		return $data;
	}
	$is_list = array() !== $data && array_keys( $data ) === range( 0, count( $data ) - 1 );
	foreach ( $data as $key => $value ) {
		$data[ $key ] = learning_resources_schema_prune( $value );
		if ( '' === $data[ $key ] || null === $data[ $key ] || array() === $data[ $key ] ) {
			unset( $data[ $key ] );
		}
	}
	// Re-index lists, otherwise json_encode would turn a list with gaps into an object.
	return $is_list ? array_values( $data ) : $data;
}

function learning_resources_schema_person( $user_id ) {
	$user = get_userdata( (int) $user_id );
	if ( ! $user ) {
		return array();
	}
	return array( '@type' => 'Person', 'name' => $user->display_name, 'url' => get_author_posts_url( $user->ID ) );
}

function learning_resources_schema_publisher() {
	return array( '@type' => 'Organization', 'name' => wp_strip_all_tags( get_bloginfo( 'name' ) ), 'url' => home_url( '/' ) );
}

function learning_resources_schema_description( $post, $fallback = '' ) {
	$text = '' !== trim( (string) $fallback ) ? $fallback : get_the_excerpt( $post );
	return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) );
}

/** Plain-text instructions for a HowToStep, falling back to the step title. */
function learning_resources_schema_step_text( $step, $index ) {
	$text = isset( $step['content'] ) ? trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $step['content'] ) ) ) : '';
	return '' !== $text ? $text : learning_resources_step_title( $step, $index );
}

function learning_resources_schema_tutorial( $post ) {
	$url      = get_permalink( $post );
	$minutes  = (int) get_post_meta( $post->ID, 'tutorial_duration', true );
	$levels   = learning_resources_term_names( $post->ID, 'learning_level' );
	$modules  = wp_get_post_terms( $post->ID, 'learning_module' );
	$part_of  = array();
	if ( ! is_wp_error( $modules ) && $modules ) {
		$link = get_term_link( $modules[0] );
		$part_of = array( '@type' => 'CreativeWorkSeries', 'name' => $modules[0]->name, 'url' => is_wp_error( $link ) ? '' : $link );
	}

	$steps = array();
	foreach ( learning_resources_get_tutorial_steps( $post->ID ) as $index => $step ) {
		$steps[] = array(
			'@type'    => 'HowToStep',
			'position' => $index + 1,
			'name'     => learning_resources_step_title( $step, $index ),
			'text'     => learning_resources_schema_step_text( $step, $index ),
			'url'      => $url . '#' . learning_resources_step_anchor( $step, $index ),
		);
	}

	return array(
		'@context'            => 'https://schema.org',
		'@type'               => array( 'LearningResource', 'HowTo' ),
		'@id'                 => $url . '#tutorial',
		'url'                 => $url,
		'name'                => get_the_title( $post ),
		'description'         => learning_resources_schema_description( $post, get_post_meta( $post->ID, 'tutorial_intro', true ) ),
		'inLanguage'          => get_bloginfo( 'language' ),
		'datePublished'       => get_the_date( 'c', $post ),
		'dateModified'        => get_the_modified_date( 'c', $post ),
		'author'              => learning_resources_schema_person( $post->post_author ),
		'publisher'           => learning_resources_schema_publisher(),
		'image'               => get_the_post_thumbnail_url( $post, 'full' ),
		'learningResourceType' => 'Tutorial',
		'educationalLevel'    => $levels ? $levels[0] : '',
		'timeRequired'        => $minutes > 0 ? 'PT' . $minutes . 'M' : '',
		'teaches'             => array_values( (array) get_post_meta( $post->ID, 'tutorial_outcomes', true ) ),
		'competencyRequired'  => array_values( (array) get_post_meta( $post->ID, 'tutorial_prerequisites', true ) ),
		'keywords'            => implode( ', ', learning_resources_term_names( $post->ID, 'learning_topic' ) ),
		'isPartOf'            => $part_of,
		'step'                => $steps,
	);
}

/** Local date-time plus timezone to ISO 8601, or an empty string. */
function learning_resources_schema_datetime( $local, $timezone ) {
	if ( ! $local ) {
		return '';
	}
	try {
		$zone = $timezone ? new DateTimeZone( $timezone ) : wp_timezone();
		return ( new DateTimeImmutable( $local, $zone ) )->format( 'c' );
	} catch ( Exception $e ) {
		return '';
	}
}

/** Reads an amount and currency from text such as "$1,200" or "GBP 45". Returns an empty array if unsure. */
function learning_resources_parse_price( $text ) {
	$text = preg_replace( '/(?<=\d),(?=\d{3}\b)/', '', (string) $text );
	if ( ! preg_match( '/(\d+(?:[.,]\d{1,2})?)/', $text, $amount ) ) {
		return array();
	}
	$currency = '';
	foreach ( array( '$' => 'USD', '£' => 'GBP', '€' => 'EUR' ) as $symbol => $code ) {
		if ( false !== strpos( $text, $symbol ) ) {
			$currency = $code;
			break;
		}
	}
	if ( preg_match( '/\b([A-Z]{3})\b/', $text, $code ) ) {
		$currency = $code[1];
	}
	$currency = apply_filters( 'learning_resources_price_currency', $currency, $text );
	return $currency ? array( 'price' => str_replace( ',', '.', $amount[1] ), 'priceCurrency' => $currency ) : array();
}

function learning_resources_schema_workshop( $post ) {
	$url      = get_permalink( $post );
	$meta     = function ( $key ) use ( $post ) { return get_post_meta( $post->ID, $key, true ); };
	$timezone = $meta( 'workshop_timezone' );
	$format   = $meta( 'workshop_format' );
	$status   = $meta( 'workshop_status' );
	$venue    = $meta( 'workshop_venue' );
	$total    = (int) $meta( 'workshop_seats_total' );

	$online = array( '@type' => 'VirtualLocation', 'url' => $url );
	$place  = array( '@type' => 'Place', 'name' => $venue );
	if ( 'in_person' === $format ) {
		$mode     = 'https://schema.org/OfflineEventAttendanceMode';
		$location = $place;
	} elseif ( 'hybrid' === $format ) {
		$mode     = 'https://schema.org/MixedEventAttendanceMode';
		$location = array_values( array_filter( array( $online, $venue ? $place : array() ) ) );
	} else {
		$mode     = 'https://schema.org/OnlineEventAttendanceMode';
		$location = $online;
	}

	$availability = array(
		'open'      => 'https://schema.org/InStock',
		'waitlist'  => 'https://schema.org/SoldOut',
		'closed'    => 'https://schema.org/SoldOut',
		'cancelled' => 'https://schema.org/Discontinued',
	);
	$offer = array_merge(
		array(
			'@type'        => 'Offer',
			'url'          => $meta( 'workshop_registration_url' ) ? $meta( 'workshop_registration_url' ) : $url,
			'availability' => isset( $availability[ $status ] ) ? $availability[ $status ] : $availability['open'],
		),
		learning_resources_parse_price( $meta( 'workshop_price' ) )
	);

	$facilitator = $meta( 'workshop_facilitator_name' );

	return array(
		'@context'            => 'https://schema.org',
		'@type'               => 'Event',
		'@id'                 => $url . '#workshop',
		'url'                 => $url,
		'name'                => get_the_title( $post ),
		'description'         => learning_resources_schema_description( $post ),
		'image'               => get_the_post_thumbnail_url( $post, 'full' ),
		'startDate'           => learning_resources_schema_datetime( $meta( 'workshop_start' ), $timezone ),
		'endDate'             => learning_resources_schema_datetime( $meta( 'workshop_end' ), $timezone ),
		'eventStatus'         => 'cancelled' === $status ? 'https://schema.org/EventCancelled' : 'https://schema.org/EventScheduled',
		'eventAttendanceMode' => $mode,
		'location'            => $location,
		'organizer'           => learning_resources_schema_publisher(),
		'performer'           => $facilitator ? array( '@type' => 'Person', 'name' => $facilitator, 'description' => $meta( 'workshop_facilitator_bio' ) ) : array(),
		'remainingAttendeeCapacity' => $total > 0 ? (int) $meta( 'workshop_seats_remaining' ) : '',
		'maximumAttendeeCapacity'   => $total > 0 ? $total : '',
		'keywords'            => implode( ', ', learning_resources_term_names( $post->ID, 'learning_topic' ) ),
		'offers'              => $offer,
	);
}

function learning_resources_schema_blogposting( $post ) {
	$url = get_permalink( $post );
	return array(
		'@context'      => 'https://schema.org',
		'@type'         => 'BlogPosting',
		'@id'           => $url . '#article',
		'mainEntityOfPage' => $url,
		'headline'      => get_the_title( $post ),
		'description'   => learning_resources_schema_description( $post ),
		'image'         => get_the_post_thumbnail_url( $post, 'full' ),
		'datePublished' => get_the_date( 'c', $post ),
		'dateModified'  => get_the_modified_date( 'c', $post ),
		'author'        => learning_resources_schema_person( $post->post_author ),
		'publisher'     => learning_resources_schema_publisher(),
		'inLanguage'    => get_bloginfo( 'language' ),
	);
}

function learning_resources_output_schema() {
	if ( ! is_singular() || ! learning_resources_ai_enabled( 'schema' ) ) {
		return;
	}
	$post = get_queried_object();
	if ( ! $post instanceof WP_Post || post_password_required( $post ) ) {
		return;
	}

	$data = array();
	if ( 'tutorial' === $post->post_type ) {
		$data = learning_resources_schema_tutorial( $post );
	} elseif ( 'workshop' === $post->post_type ) {
		$data = learning_resources_schema_workshop( $post );
	} elseif ( 'post' === $post->post_type && ! learning_resources_seo_plugin_active() ) {
		$data = learning_resources_schema_blogposting( $post );
	}

	$data = apply_filters( 'learning_resources_schema', $data, $post );
	if ( empty( $data ) ) {
		return;
	}

	echo '<script type="application/ld+json">' . wp_json_encode( learning_resources_schema_prune( $data ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with HEX_TAG and HEX_AMP.
}
add_action( 'wp_head', 'learning_resources_output_schema', 20 );
