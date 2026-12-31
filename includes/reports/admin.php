<?php
/**
 * Reports admin: the Learning reports screen, workshop registrations, CSV export and settings.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function learning_resources_reports_capability() {
	return (string) apply_filters( 'learning_resources_reports_capability', 'edit_others_posts' );
}

function learning_resources_reports_menu() {
	$cap = learning_resources_reports_capability();
	add_menu_page( __( 'Learning reports', 'learning-resources' ), __( 'Learning reports', 'learning-resources' ), $cap, 'learning-resources-reports', 'learning_resources_reports_render_overview', 'dashicons-chart-bar', 27 );
	add_submenu_page( 'learning-resources-reports', __( 'Learning reports', 'learning-resources' ), __( 'Overview', 'learning-resources' ), $cap, 'learning-resources-reports', 'learning_resources_reports_render_overview' );
	add_submenu_page( 'learning-resources-reports', __( 'Workshop registrations', 'learning-resources' ), __( 'Registrations', 'learning-resources' ), $cap, 'learning-resources-registrations', 'learning_resources_reports_render_registrations' );
}
add_action( 'admin_menu', 'learning_resources_reports_menu' );

/** Styles for the reports screens, shared look with the Intelligent Code dashboards. */
function learning_resources_reports_admin_assets() {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! in_array( $page, array( 'learning-resources-reports', 'learning-resources-registrations' ), true ) ) {
		return;
	}
	$file = 'assets/css/reports-admin.css';
	wp_enqueue_style( 'learning-resources-reports-admin', plugins_url( $file, LEARNING_RESOURCES_FILE ), array(), (string) filemtime( LEARNING_RESOURCES_DIR . $file ) );
}
add_action( 'admin_enqueue_scripts', 'learning_resources_reports_admin_assets' );

/** Page header: eyebrow, title, one line of context and optional action buttons. */
function learning_resources_reports_hero( $eyebrow, $title, $text, $actions = array() ) {
	echo '<section class="lr-dash-hero"><div class="lr-dash-hero__copy">';
	printf( '<span class="lr-dash-eyebrow">%1$s</span><h1>%2$s</h1><p>%3$s</p>', esc_html( $eyebrow ), esc_html( $title ), esc_html( $text ) );
	echo '</div>';
	if ( $actions ) {
		echo '<div class="lr-dash-hero__actions">';
		foreach ( $actions as $i => $action ) {
			printf( '<a class="button%1$s" href="%2$s">%3$s</a> ', 0 === $i ? ' button-primary' : '', esc_url( $action['url'] ), esc_html( $action['label'] ) );
		}
		echo '</div>';
	}
	echo '</section>';
}

/** 7 / 30 / 90 days / 12 months switcher. */
function learning_resources_reports_range_picker( $days, $page ) {
	$items = array(
		7   => __( '7 days', 'learning-resources' ),
		30  => __( '30 days', 'learning-resources' ),
		90  => __( '90 days', 'learning-resources' ),
		365 => __( '12 months', 'learning-resources' ),
	);
	echo '<div class="lr-dash-toolbar"><nav class="lr-dash-range" aria-label="' . esc_attr__( 'Date range', 'learning-resources' ) . '">';
	foreach ( $items as $value => $label ) {
		$active = (int) $days === $value;
		printf(
			'<a href="%1$s" class="%2$s"%3$s>%4$s</a>',
			esc_url( add_query_arg( array( 'page' => $page, 'range' => $value ), admin_url( 'admin.php' ) ) ),
			$active ? 'is-active' : '',
			$active ? ' aria-current="true"' : '',
			esc_html( $label )
		);
	}
	/* translators: %d: number of days */
	echo '</nav><span class="lr-dash-toolbar__label">' . esc_html( 365 === (int) $days ? __( 'Last 12 months', 'learning-resources' ) : sprintf( __( 'Last %d days', 'learning-resources' ), (int) $days ) ) . '</span></div>';
}

/** A headline number card. $value null shows a dash. */
function learning_resources_reports_card( $label, $value, $note = '' ) {
	printf(
		'<div class="lr-dash-stat"><strong>%1$s</strong><span>%2$s</span>%3$s</div>',
		esc_html( null === $value ? '–' : $value ),
		esc_html( $label ),
		$note ? '<small>' . esc_html( $note ) . '</small>' : ''
	);
}

/** Open a white panel with a heading and an optional action (already escaped HTML). */
function learning_resources_reports_panel_open( $title, $action = '', $class = '' ) {
	printf( '<section class="lr-dash-card %1$s"><div class="lr-dash-card__head"><h2>%2$s</h2>%3$s</div>', esc_attr( $class ), esc_html( $title ), wp_kses_post( $action ) );
}

function learning_resources_reports_panel_close() {
	echo '</section>';
}

function learning_resources_reports_count_badge( $n ) {
	return '<span class="lr-dash-count">' . esc_html( number_format_i18n( (int) $n ) ) . '</span>';
}

function learning_resources_reports_empty( $text ) {
	echo '<div class="lr-dash-empty"><p>' . esc_html( $text ) . '</p></div>';
}

/** Views per day as an inline SVG bar chart (no script), with a text summary for screen readers. */
function learning_resources_reports_chart( $series ) {
	$total = array_sum( $series );
	if ( ! $series || ! $total ) {
		learning_resources_reports_empty( __( 'No views counted in this period yet.', 'learning-resources' ) );
		return;
	}
	$days   = array_keys( $series );
	$counts = array_values( $series );
	$count  = count( $counts );
	$max    = max( 1, max( $counts ) );
	$peak   = array_search( $max, $counts, true );
	$width  = 760;
	$height = 200;
	$left   = 40;
	$right  = 8;
	$top    = 12;
	$bottom = 26;
	$plot_w = $width - $left - $right;
	$plot_h = $height - $top - $bottom;
	$slot   = $plot_w / $count;
	$bar_w  = max( 1.5, $slot * ( $count > 60 ? 0.78 : 0.62 ) );
	$ticks  = array_values( array_unique( array( 0, (int) ceil( $max / 2 ), $max ) ) );
	/* translators: 1: total views, 2: number of days, 3: busiest day, 4: views that day */
	$summary = sprintf( __( '%1$s views over %2$d days. Busiest day: %3$s with %4$s.', 'learning-resources' ), number_format_i18n( $total ), $count, date_i18n( 'M j', strtotime( $days[ $peak ] ) ), number_format_i18n( $max ) );

	printf( '<svg class="lr-dash-chart" viewBox="0 0 %1$d %2$d" role="img" aria-label="%3$s" preserveAspectRatio="xMidYMid meet"><title>%4$s</title>', (int) $width, (int) $height, esc_attr( $summary ), esc_html( $summary ) );
	foreach ( $ticks as $tick ) {
		$y = round( $top + $plot_h - ( $tick / $max ) * $plot_h, 1 );
		printf( '<line class="lr-dash-chart__grid" x1="%1$d" x2="%2$d" y1="%3$s" y2="%3$s" /><text class="lr-dash-chart__tick" x="%4$d" y="%5$s" text-anchor="end">%6$s</text>', (int) $left, (int) ( $width - $right ), esc_attr( $y ), (int) ( $left - 8 ), esc_attr( $y + 4 ), esc_html( number_format_i18n( $tick ) ) );
	}
	foreach ( $counts as $i => $n ) {
		$bar_h = $n > 0 ? max( 2, ( $n / $max ) * $plot_h ) : 0;
		$x     = $left + $i * $slot + ( $slot - $bar_w ) / 2;
		/* translators: 1: date, 2: views */
		$tip = sprintf( _n( '%1$s: %2$s view', '%1$s: %2$s views', $n, 'learning-resources' ), date_i18n( 'M j, Y', strtotime( $days[ $i ] ) ), number_format_i18n( $n ) );
		printf( '<rect class="lr-dash-chart__bar%1$s" x="%2$s" y="%3$s" width="%4$s" height="%5$s" rx="2"><title>%6$s</title></rect>', 0 === $n ? ' is-empty' : '', esc_attr( round( $x, 2 ) ), esc_attr( round( $top + $plot_h - $bar_h, 2 ) ), esc_attr( round( $bar_w, 2 ) ), esc_attr( round( $bar_h, 2 ) ), esc_html( $tip ) );
	}
	foreach ( array_unique( array( 0, (int) floor( ( $count - 1 ) / 2 ), $count - 1 ) ) as $i ) {
		$anchor = 0 === $i ? 'start' : ( $count - 1 === $i ? 'end' : 'middle' );
		printf( '<text class="lr-dash-chart__label" x="%1$s" y="%2$d" text-anchor="%3$s">%4$s</text>', esc_attr( round( $left + $i * $slot + $slot / 2, 1 ) ), (int) ( $height - 6 ), esc_attr( $anchor ), esc_html( date_i18n( 'M j', strtotime( $days[ $i ] ) ) ) );
	}
	echo '</svg>';
}

/** A meter bar sized against the largest value. */
function learning_resources_reports_meter( $value, $max ) {
	return '<span class="lr-dash-meter" aria-hidden="true"><span style="width:' . esc_attr( max( 3, (int) round( (int) $value / max( 1, (int) $max ) * 100 ) ) ) . '%"></span></span>';
}

/** Workshops to report on: all upcoming, plus past ones that started within the period. */
function learning_resources_reports_workshops( $days ) {
	$since = wp_date( 'Y-m-d\TH:i', time() - (int) $days * DAY_IN_SECONDS );
	return get_posts( array(
		'post_type'      => 'workshop',
		'post_status'    => 'publish',
		'posts_per_page' => 100,
		'meta_key'       => 'workshop_start',
		'orderby'        => 'meta_value',
		'order'          => 'ASC',
		'meta_query'     => array( array( 'key' => 'workshop_start', 'value' => $since, 'compare' => '>=', 'type' => 'CHAR' ) ),
	) );
}

/** Numbers for one workshop row. */
function learning_resources_reports_workshop_row( $post ) {
	$counts = learning_resources_registration_counts( $post->ID );
	$total  = (int) get_post_meta( $post->ID, 'workshop_seats_total', true );
	$start  = (string) get_post_meta( $post->ID, 'workshop_start', true );
	$past   = $start && $start < wp_date( 'Y-m-d\TH:i' );
	return array(
		'id'         => $post->ID,
		'title'      => get_the_title( $post ),
		'start'      => $start,
		'past'       => $past,
		'seats'      => $total,
		'registered' => $counts['registered'],
		'waitlist'   => $counts['waitlist'],
		'cancelled'  => $counts['cancelled'],
		'attended'   => $counts['attended'],
		'no_shows'   => $past ? max( 0, $counts['registered'] - $counts['attended'] ) : null,
		'fill_rate'  => learning_resources_reports_rate( $counts['registered'], $total ),
	);
}

function learning_resources_reports_registrations_since( $days ) {
	global $wpdb;
	$table = learning_resources_reports_table( 'registrations' );
	$since = gmdate( 'Y-m-d H:i:s', time() - (int) $days * DAY_IN_SECONDS );
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status <> 'cancelled' AND created_at >= %s", $since ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

function learning_resources_reports_render_overview() {
	if ( ! current_user_can( learning_resources_reports_capability() ) ) {
		return;
	}
	$days     = learning_resources_reports_range_days( isset( $_GET['range'] ) ? wp_unslash( $_GET['range'] ) : 30 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$tracking = learning_resources_reports_tracking_enabled();
	$views    = learning_resources_reports_totals( 'view', $days );
	$reg_url  = add_query_arg( array( 'page' => 'learning-resources-registrations' ), admin_url( 'admin.php' ) );

	echo '<div class="wrap lr-dash">';
	echo '<h1 class="screen-reader-text">' . esc_html__( 'Learning reports', 'learning-resources' ) . '</h1>';
	learning_resources_reports_hero(
		__( 'LEARNING REPORTS', 'learning-resources' ),
		__( 'How people learn on your site', 'learning-resources' ),
		__( 'Views, progress through learning paths and workshop registrations. Views count one visit per page per person per day, with no cookies.', 'learning-resources' ),
		array(
			array( 'label' => __( 'Workshop registrations', 'learning-resources' ), 'url' => $reg_url ),
			array( 'label' => __( 'Settings', 'learning-resources' ), 'url' => admin_url( 'options-general.php?page=learning-resources' ) ),
		)
	);
	learning_resources_reports_range_picker( $days, 'learning-resources-reports' );

	if ( ! $tracking ) {
		echo '<div class="notice notice-info inline lr-dash-notice"><p>' . wp_kses_post( sprintf(
			/* translators: %s: settings URL */
			__( 'Page statistics are off, so views and learning-path progress are not being counted. Turn them on in <a href="%s">Settings &gt; Learning Resources</a>. Workshop registrations are always recorded.', 'learning-resources' ),
			esc_url( admin_url( 'options-general.php?page=learning-resources' ) )
		) ) . '</p></div>';
	}

	// Headline numbers.
	$by_type = array( 'tutorial' => 0, 'workshop' => 0, 'post' => 0 );
	foreach ( $views as $id => $total ) {
		$type = get_post_type( $id );
		if ( isset( $by_type[ $type ] ) ) {
			$by_type[ $type ] += $total;
		}
	}
	$rows      = array_map( 'learning_resources_reports_workshop_row', learning_resources_reports_workshops( $days ) );
	$waitlist  = array_sum( wp_list_pluck( $rows, 'waitlist' ) );
	$past_rows = array_filter( $rows, function ( $row ) { return $row['past']; } );
	$attend    = learning_resources_reports_rate( array_sum( wp_list_pluck( $past_rows, 'attended' ) ), array_sum( wp_list_pluck( $past_rows, 'registered' ) ) );

	echo '<div class="lr-dash-stats">';
	learning_resources_reports_card( __( 'Tutorial views', 'learning-resources' ), $tracking ? number_format_i18n( $by_type['tutorial'] ) : null );
	learning_resources_reports_card( __( 'Workshop page views', 'learning-resources' ), $tracking ? number_format_i18n( $by_type['workshop'] ) : null );
	learning_resources_reports_card( __( 'Insight views', 'learning-resources' ), $tracking ? number_format_i18n( $by_type['post'] ) : null );
	learning_resources_reports_card( __( 'New registrations', 'learning-resources' ), number_format_i18n( learning_resources_reports_registrations_since( $days ) ) );
	learning_resources_reports_card( __( 'On waitlists', 'learning-resources' ), number_format_i18n( $waitlist ), __( 'Upcoming and recent workshops', 'learning-resources' ) );
	learning_resources_reports_card( __( 'Attendance', 'learning-resources' ), null === $attend ? null : $attend . '%', __( 'Workshops that have run', 'learning-resources' ) );
	echo '</div>';

	if ( $tracking ) {
		$trend = learning_resources_reports_daily( 'view', $days );
		learning_resources_reports_panel_open( __( 'Views over time', 'learning-resources' ), learning_resources_reports_count_badge( array_sum( $trend ) ) );
		learning_resources_reports_chart( $trend );
		learning_resources_reports_panel_close();
	}

	// Workshops.
	learning_resources_reports_panel_open( __( 'Workshops', 'learning-resources' ), '<a class="lr-dash-action" href="' . esc_url( $reg_url ) . '">' . esc_html__( 'All registrations', 'learning-resources' ) . ' &rarr;</a>' );
	if ( ! $rows ) {
		learning_resources_reports_empty( __( 'No upcoming or recent workshops.', 'learning-resources' ) );
	} else {
		echo '<div class="lr-dash-table-wrap"><table class="lr-dash-table"><thead><tr><th>' . esc_html__( 'Workshop', 'learning-resources' ) . '</th><th>' . esc_html__( 'Date', 'learning-resources' ) . '</th><th class="num">' . esc_html__( 'Seats', 'learning-resources' ) . '</th><th class="num">' . esc_html__( 'Registered', 'learning-resources' ) . '</th><th class="num">' . esc_html__( 'Waitlist', 'learning-resources' ) . '</th><th class="num">' . esc_html__( 'Attended', 'learning-resources' ) . '</th><th class="num">' . esc_html__( 'No-shows', 'learning-resources' ) . '</th><th>' . esc_html__( 'Full', 'learning-resources' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$link = add_query_arg( array( 'page' => 'learning-resources-registrations', 'workshop' => $row['id'] ), admin_url( 'admin.php' ) );
			printf(
				'<tr><td><a href="%1$s"><strong>%2$s</strong></a></td><td>%3$s</td><td class="num">%4$s</td><td class="num">%5$d</td><td class="num">%6$d</td><td class="num">%7$s</td><td class="num">%8$s</td><td class="lr-dash-fill">%9$s</td></tr>',
				esc_url( $link ),
				esc_html( $row['title'] ),
				esc_html( learning_resources_workshop_when_text( $row['id'] ) ),
				$row['seats'] ? (int) $row['seats'] : esc_html__( 'No limit', 'learning-resources' ),
				(int) $row['registered'],
				(int) $row['waitlist'],
				$row['past'] ? (int) $row['attended'] : '<span class="lr-dash-muted">' . esc_html__( 'Not yet', 'learning-resources' ) . '</span>',
				null === $row['no_shows'] ? '<span class="lr-dash-muted">–</span>' : (int) $row['no_shows'],
				null === $row['fill_rate'] ? '<span class="lr-dash-muted">–</span>' : learning_resources_reports_meter( min( 100, $row['fill_rate'] ), 100 ) . '<strong>' . (int) $row['fill_rate'] . '%</strong>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the meter helper.
			);
		}
		echo '</tbody></table></div>';
	}
	learning_resources_reports_panel_close();

	// Learning paths.
	if ( ! $tracking ) {
		learning_resources_reports_panel_open( __( 'Learning paths', 'learning-resources' ) );
		learning_resources_reports_empty( __( 'Turn on page statistics to see learning-path progress.', 'learning-resources' ) );
		learning_resources_reports_panel_close();
	} else {
		$funnels = learning_resources_reports_path_funnels( $days );
		if ( ! $funnels ) {
			learning_resources_reports_panel_open( __( 'Learning paths', 'learning-resources' ) );
			learning_resources_reports_empty( __( 'No Modules with two or more published tutorials yet.', 'learning-resources' ) );
			learning_resources_reports_panel_close();
		}
		echo '<div class="lr-dash-grid">';
		foreach ( $funnels as $funnel ) {
			$top = max( 1, max( wp_list_pluck( $funnel['steps'], 'views' ) ) );
			/* translators: %s: Module name */
			learning_resources_reports_panel_open( sprintf( __( 'Path: %s', 'learning-resources' ), $funnel['name'] ) );
			echo '<p class="lr-dash-muted lr-dash-intro">' . esc_html__( 'Views per lesson, and how many went straight on to the next one.', 'learning-resources' ) . '</p><ol class="lr-dash-steps">';
			foreach ( $funnel['steps'] as $i => $step ) {
				$went_on = null === $step['continued']
					? esc_html__( 'Last lesson', 'learning-resources' )
					/* translators: 1: people who went on, 2: percentage */
					: esc_html( null === $step['continue_rate'] ? sprintf( __( '%d went on', 'learning-resources' ), (int) $step['continued'] ) : sprintf( __( '%1$d went on (%2$d%%)', 'learning-resources' ), (int) $step['continued'], (int) $step['continue_rate'] ) );
				printf(
					'<li class="%1$s"><span class="lr-dash-steps__num">%2$d</span><div class="lr-dash-steps__text"><a href="%3$s">%4$s</a>%5$s<small>%6$s</small></div>%7$s<strong class="lr-dash-steps__count" title="%8$s">%9$s</strong></li>',
					$step['biggest_drop'] ? 'is-drop' : '',
					(int) $i + 1,
					esc_url( get_edit_post_link( $step['id'] ) ),
					esc_html( $step['title'] ),
					$step['biggest_drop'] ? ' <span class="lr-dash-badge lr-dash-badge--warn">' . esc_html__( 'Biggest drop', 'learning-resources' ) . '</span>' : '',
					$went_on, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
					learning_resources_reports_meter( $step['views'], $top ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					esc_attr__( 'Views', 'learning-resources' ),
					esc_html( number_format_i18n( (int) $step['views'] ) )
				);
			}
			echo '</ol>';
			learning_resources_reports_panel_close();
		}
		echo '</div>';
	}

	echo '<div class="lr-dash-grid">';

	// Most viewed.
	learning_resources_reports_panel_open( __( 'Most viewed', 'learning-resources' ) );
	if ( ! $tracking ) {
		learning_resources_reports_empty( __( 'Turn on page statistics to see the most viewed pages.', 'learning-resources' ) );
	} elseif ( ! $views ) {
		learning_resources_reports_empty( __( 'No views counted yet in this period.', 'learning-resources' ) );
	} else {
		arsort( $views );
		$top = max( 1, reset( $views ) );
		echo '<ol class="lr-dash-ranked">';
		foreach ( array_slice( $views, 0, 10, true ) as $id => $total ) {
			$type = get_post_type_object( get_post_type( $id ) );
			printf(
				'<li><div class="lr-dash-ranked__text"><a href="%1$s">%2$s</a><span class="lr-dash-badge">%3$s</span></div>%4$s<strong>%5$s</strong></li>',
				esc_url( get_permalink( $id ) ),
				esc_html( get_the_title( $id ) ),
				esc_html( $type ? $type->labels->singular_name : '' ),
				learning_resources_reports_meter( $total, $top ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_html( number_format_i18n( (int) $total ) )
			);
		}
		echo '</ol>';
	}
	learning_resources_reports_panel_close();

	// Intelligent Code Assistant, when installed: in-lesson engagement lives there, so show it rather than tracking it twice.
	learning_resources_reports_panel_open( __( 'Inside lessons', 'learning-resources' ) );
	if ( function_exists( 'intelligent_code_assistant_get_event_totals' ) && function_exists( 'intelligent_code_assistant_get_insights_range' ) ) {
		$range  = intelligent_code_assistant_get_insights_range();
		$totals = (array) intelligent_code_assistant_get_event_totals( $range );
		$get    = function ( $key ) use ( $totals ) { return isset( $totals[ $key ] ) ? (int) $totals[ $key ] : 0; };
		$items  = array(
			__( 'Code interactions', 'learning-resources' ) => $get( 'total_interactions' ),
			__( 'Code explanations', 'learning-resources' ) => $get( 'explain_code' ),
			__( 'Line explanations', 'learning-resources' ) => $get( 'explain_line' ),
			__( 'Questions asked', 'learning-resources' )   => $get( 'ask_question' ),
			__( 'Marked complete', 'learning-resources' )   => $get( 'mark_complete' ),
		);
		echo '<ul class="lr-dash-list">';
		foreach ( $items as $label => $n ) {
			printf( '<li><span>%1$s</span><strong>%2$s</strong></li>', esc_html( $label ), esc_html( number_format_i18n( $n ) ) );
		}
		echo '</ul>';
		printf(
			'<a class="lr-dash-link" href="%1$s"><strong>%2$s</strong><span>%3$s</span></a>',
			esc_url( admin_url( 'admin.php?page=intelligent-code-assistant-reader-insights' ) ),
			esc_html__( 'Reader Insights', 'learning-resources' ),
			esc_html__( 'From Intelligent Code Assistant: which code examples readers struggle with, and what they ask.', 'learning-resources' )
		);
	} else {
		learning_resources_reports_empty( __( 'Install the Intelligent Code Assistant plugin to see how readers use code examples inside lessons: explanations, questions, completions and content gaps.', 'learning-resources' ) );
	}
	learning_resources_reports_panel_close();

	echo '</div></div>';
}

/* ------------------------------------------------------------------ Registrations screen */

function learning_resources_reports_render_registrations() {
	if ( ! current_user_can( learning_resources_reports_capability() ) ) {
		return;
	}
	$workshops = get_posts( array( 'post_type' => 'workshop', 'post_status' => array( 'publish', 'future', 'draft', 'private' ), 'posts_per_page' => 200, 'meta_key' => 'workshop_start', 'orderby' => 'meta_value', 'order' => 'DESC' ) );
	$selected  = isset( $_GET['workshop'] ) ? (int) $_GET['workshop'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! $selected && $workshops ) {
		$upcoming = array_filter( $workshops, function ( $w ) { return (string) get_post_meta( $w->ID, 'workshop_start', true ) >= wp_date( 'Y-m-d\TH:i' ); } );
		$selected = $upcoming ? end( $upcoming )->ID : $workshops[0]->ID;
	}

	echo '<div class="wrap lr-dash">';
	echo '<h1 class="screen-reader-text">' . esc_html__( 'Workshop registrations', 'learning-resources' ) . '</h1>';
	learning_resources_reports_hero(
		__( 'LEARNING REPORTS', 'learning-resources' ),
		__( 'Workshop registrations', 'learning-resources' ),
		__( 'Who has registered, the waitlist and attendance for each workshop. Cancelling a seat offers it to the first person on the waitlist.', 'learning-resources' ),
		array( array( 'label' => __( 'Back to overview', 'learning-resources' ), 'url' => admin_url( 'admin.php?page=learning-resources-reports' ) ) )
	);
	if ( isset( $_GET['lr_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="notice notice-success is-dismissible lr-dash-notice"><p>' . esc_html__( 'Saved.', 'learning-resources' ) . '</p></div>';
	}
	if ( ! $workshops ) {
		learning_resources_reports_panel_open( __( 'Workshops', 'learning-resources' ) );
		learning_resources_reports_empty( __( 'There are no workshops yet.', 'learning-resources' ) );
		learning_resources_reports_panel_close();
		echo '</div>';
		return;
	}

	echo '<form method="get" class="lr-dash-toolbar"><input type="hidden" name="page" value="learning-resources-registrations"><label class="lr-dash-select"><span>' . esc_html__( 'Workshop', 'learning-resources' ) . '</span> <select name="workshop" onchange="this.form.submit()">';
	foreach ( $workshops as $workshop ) {
		$start = (string) get_post_meta( $workshop->ID, 'workshop_start', true );
		printf( '<option value="%1$d" %2$s>%3$s%4$s</option>', (int) $workshop->ID, selected( $selected, $workshop->ID, false ), esc_html( get_the_title( $workshop ) ), $start ? esc_html( ' (' . substr( $start, 0, 10 ) . ')' ) : '' );
	}
	echo '</select></label> <noscript><button class="button">' . esc_html__( 'Show', 'learning-resources' ) . '</button></noscript>';
	$csv = wp_nonce_url( admin_url( 'admin-post.php?action=learning_resources_registrations_csv&workshop=' . $selected ), 'lr_registrations_csv_' . $selected );
	printf( '<span class="lr-dash-toolbar__actions"><a class="button" href="%1$s">%2$s</a> <a class="button" href="%3$s">%4$s</a></span></form>', esc_url( $csv ), esc_html__( 'Download CSV', 'learning-resources' ), esc_url( get_permalink( $selected ) ), esc_html__( 'View workshop page', 'learning-resources' ) );

	$row  = learning_resources_reports_workshop_row( get_post( $selected ) );
	$list = learning_resources_get_registrations( $selected );
	echo '<div class="lr-dash-stats">';
	learning_resources_reports_card( __( 'Registered', 'learning-resources' ), number_format_i18n( $row['registered'] ), $row['seats'] ? sprintf( /* translators: %d: seats */ __( 'Of %d seats', 'learning-resources' ), $row['seats'] ) : __( 'No seat limit', 'learning-resources' ) );
	learning_resources_reports_card( __( 'Waitlist', 'learning-resources' ), number_format_i18n( $row['waitlist'] ) );
	learning_resources_reports_card( __( 'Attended', 'learning-resources' ), $row['past'] ? number_format_i18n( $row['attended'] ) : null, $row['past'] ? '' : __( 'Tick people off on the day', 'learning-resources' ) );
	learning_resources_reports_card( __( 'Cancelled', 'learning-resources' ), number_format_i18n( $row['cancelled'] ) );
	echo '</div>';

	learning_resources_reports_panel_open( get_the_title( $selected ), learning_resources_reports_count_badge( count( $list ) ) );
	if ( ! $list ) {
		learning_resources_reports_empty( __( 'No registrations yet. Add the Workshop Registration block to the workshop page (the Code Crafted theme includes it) so people can sign up.', 'learning-resources' ) );
		learning_resources_reports_panel_close();
		echo '</div>';
		return;
	}

	echo '<div class="lr-dash-table-wrap"><table class="lr-dash-table"><thead><tr><th>' . esc_html__( 'Name', 'learning-resources' ) . '</th><th>' . esc_html__( 'Email', 'learning-resources' ) . '</th><th>' . esc_html__( 'Status', 'learning-resources' ) . '</th><th>' . esc_html__( 'Registered', 'learning-resources' ) . '</th><th>' . esc_html__( 'Came from', 'learning-resources' ) . '</th><th>' . esc_html__( 'Attended', 'learning-resources' ) . '</th><th></th></tr></thead><tbody>';
	foreach ( $list as $reg ) {
		$action = function ( $do, $label, $class = 'button button-small' ) use ( $reg, $selected ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=learning_resources_registration_action&do=' . $do . '&id=' . (int) $reg['id'] . '&workshop=' . (int) $selected ), 'lr_registration_' . (int) $reg['id'] );
			return sprintf( '<a class="%1$s" href="%2$s">%3$s</a>', esc_attr( $class ), esc_url( $url ), esc_html( $label ) );
		};
		$attended = '';
		if ( 'registered' === $reg['status'] ) {
			$attended = $reg['attended'] ? $action( 'unattend', __( 'Yes, undo', 'learning-resources' ), 'button button-small button-primary' ) : $action( 'attend', __( 'Mark attended', 'learning-resources' ) );
		}
		printf(
			'<tr><td><strong>%1$s</strong></td><td>%2$s</td><td><span class="lr-dash-badge lr-dash-status-%3$s">%4$s</span></td><td>%5$s</td><td>%6$s</td><td>%7$s</td><td class="lr-dash-row-actions">%8$s</td></tr>',
			esc_html( '' !== $reg['name'] ? $reg['name'] : __( '(removed)', 'learning-resources' ) ),
			esc_html( $reg['email'] ),
			esc_attr( $reg['status'] ),
			esc_html( ucfirst( $reg['status'] ) ),
			esc_html( get_date_from_gmt( $reg['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ),
			esc_html( $reg['source'] ),
			$attended, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $action.
			'cancelled' === $reg['status'] ? '' : $action( 'cancel', __( 'Cancel', 'learning-resources' ), 'button-link-delete' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);
	}
	echo '</tbody></table></div><p class="lr-dash-muted lr-dash-foot">' . esc_html__( 'Names and emails are removed automatically after the retention period set in Settings > Learning Resources.', 'learning-resources' ) . '</p>';
	learning_resources_reports_panel_close();
	echo '</div>';
}

function learning_resources_reports_registration_action() {
	$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
	check_admin_referer( 'lr_registration_' . $id );
	if ( ! current_user_can( learning_resources_reports_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'learning-resources' ) );
	}
	$do = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
	if ( 'cancel' === $do ) {
		learning_resources_cancel_registration( $id );
	} elseif ( 'attend' === $do || 'unattend' === $do ) {
		learning_resources_set_attendance( $id, 'attend' === $do );
	}
	$workshop = isset( $_GET['workshop'] ) ? (int) $_GET['workshop'] : 0;
	wp_safe_redirect( admin_url( 'admin.php?page=learning-resources-registrations&lr_done=1&workshop=' . $workshop ) );
	exit;
}
add_action( 'admin_post_learning_resources_registration_action', 'learning_resources_reports_registration_action' );

function learning_resources_reports_registrations_csv() {
	$workshop = isset( $_GET['workshop'] ) ? (int) $_GET['workshop'] : 0;
	check_admin_referer( 'lr_registrations_csv_' . $workshop );
	if ( ! current_user_can( learning_resources_reports_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'learning-resources' ) );
	}
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=registrations-' . sanitize_title( get_the_title( $workshop ) ) . '.csv' );
	$out = fopen( 'php://output', 'w' );
	fputcsv( $out, array( 'Name', 'Email', 'Status', 'Attended', 'Registered', 'Came from' ) );
	foreach ( learning_resources_get_registrations( $workshop ) as $reg ) {
		fputcsv( $out, array_map( 'learning_resources_reports_csv_cell', array( $reg['name'], $reg['email'], $reg['status'], $reg['attended'] ? 'yes' : 'no', get_date_from_gmt( $reg['created_at'] ), $reg['source'] ) ) );
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	exit;
}
add_action( 'admin_post_learning_resources_registrations_csv', 'learning_resources_reports_registrations_csv' );

/** "Registrations (n)" link on the Workshops list. */
function learning_resources_reports_row_action( $actions, $post ) {
	if ( 'workshop' === $post->post_type && current_user_can( learning_resources_reports_capability() ) ) {
		$counts = learning_resources_registration_counts( $post->ID );
		/* translators: %d: number of registrations */
		$actions['lr_registrations'] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( admin_url( 'admin.php?page=learning-resources-registrations&workshop=' . $post->ID ) ), esc_html( sprintf( __( 'Registrations (%d)', 'learning-resources' ), $counts['registered'] + $counts['waitlist'] ) ) );
	}
	return $actions;
}
add_filter( 'post_row_actions', 'learning_resources_reports_row_action', 10, 2 );

/* ------------------------------------------------------------------ Settings (on the existing Settings > Learning Resources page) */

function learning_resources_reports_sanitize_options( $input ) {
	$input = is_array( $input ) ? $input : array();
	return array(
		'tracking'       => empty( $input['tracking'] ) ? 0 : 1,
		'retention_days' => max( 1, min( 3650, (int) ( isset( $input['retention_days'] ) ? $input['retention_days'] : 180 ) ) ),
		'notify_admin'   => empty( $input['notify_admin'] ) ? 0 : 1,
	);
}

function learning_resources_reports_register_settings() {
	// Same option group as the AI settings, so one Save button stores both.
	register_setting( 'learning_resources_ai', 'learning_resources_reports', array(
		'type'              => 'array',
		'sanitize_callback' => 'learning_resources_reports_sanitize_options',
		'default'           => learning_resources_reports_defaults(),
	) );
	add_settings_section( 'learning_resources_reports_section', __( 'Reports and registration', 'learning-resources' ), function () {
		echo '<p>' . esc_html__( 'Workshop registration is always available through the Workshop Registration block. Page statistics are optional.', 'learning-resources' ) . '</p>';
	}, 'learning-resources' );

	add_settings_field( 'learning_resources_reports_tracking', __( 'Page statistics', 'learning-resources' ), function () {
		$options = learning_resources_reports_options();
		printf( '<label><input type="checkbox" name="learning_resources_reports[tracking]" value="1" %1$s> %2$s</label>', checked( ! empty( $options['tracking'] ), true, false ), esc_html__( 'Count views of tutorials, workshops and posts, and how many people go on to the next lesson in a Module. No cookies; only daily totals are stored; Do Not Track and Global Privacy Control are respected; logged-in editors are not counted.', 'learning-resources' ) );
	}, 'learning-resources', 'learning_resources_reports_section' );

	add_settings_field( 'learning_resources_reports_retention', __( 'Keep registrant details for', 'learning-resources' ), function () {
		$options = learning_resources_reports_options();
		printf( '<input type="number" min="1" max="3650" class="small-text" name="learning_resources_reports[retention_days]" value="%1$d"> %2$s', (int) $options['retention_days'], esc_html__( 'days after the workshop. Names and emails are then removed; counts and attendance are kept.', 'learning-resources' ) );
	}, 'learning-resources', 'learning_resources_reports_section' );

	add_settings_field( 'learning_resources_reports_notify', __( 'New registration emails', 'learning-resources' ), function () {
		$options = learning_resources_reports_options();
		printf( '<label><input type="checkbox" name="learning_resources_reports[notify_admin]" value="1" %1$s> %2$s</label>', checked( ! empty( $options['notify_admin'] ), true, false ), esc_html__( 'Email the site admin address when someone registers or joins a waitlist.', 'learning-resources' ) );
	}, 'learning-resources', 'learning_resources_reports_section' );
}
add_action( 'admin_init', 'learning_resources_reports_register_settings' );
