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

function learning_resources_reports_admin_css() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || false === strpos( (string) $screen->id, 'learning-resources-re' ) ) {
		return;
	}
	echo '<style>
	.lr-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:16px 0 24px}
	.lr-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:14px 16px}
	.lr-card b{display:block;font-size:26px;line-height:1.2;margin-top:4px}
	.lr-card span{color:#50575e}
	.lr-section{margin:28px 0 8px}
	.lr-bar{display:inline-block;height:8px;border-radius:4px;background:#2271b1;vertical-align:middle;margin-right:8px;min-width:2px}
	.lr-drop td{background:#fcf0f1}
	.lr-muted{color:#646970}
	.lr-trend{display:flex;align-items:flex-end;gap:2px;height:48px;margin-top:8px}
	.lr-trend i{flex:1;background:#72aee6;border-radius:2px 2px 0 0;min-height:1px}
	.lr-status-waitlist{color:#996800}.lr-status-cancelled{color:#8c8f94;text-decoration:line-through}
	</style>';
}
add_action( 'admin_head', 'learning_resources_reports_admin_css' );

function learning_resources_reports_range_picker( $days, $page ) {
	echo '<form method="get" style="margin-top:8px"><input type="hidden" name="page" value="' . esc_attr( $page ) . '"><label>' . esc_html__( 'Period', 'learning-resources' ) . ' <select name="range" onchange="this.form.submit()">';
	foreach ( array( 7, 30, 90, 365 ) as $option ) {
		/* translators: %d: number of days */
		printf( '<option value="%1$d" %2$s>%3$s</option>', (int) $option, selected( $days, $option, false ), esc_html( sprintf( __( 'Last %d days', 'learning-resources' ), $option ) ) );
	}
	echo '</select></label> <noscript><button class="button">' . esc_html__( 'Show', 'learning-resources' ) . '</button></noscript></form>';
}

function learning_resources_reports_card( $label, $value, $note = '' ) {
	printf( '<div class="lr-card"><span>%1$s</span><b>%2$s</b>%3$s</div>', esc_html( $label ), esc_html( null === $value ? '–' : $value ), $note ? '<span class="lr-muted">' . esc_html( $note ) . '</span>' : '' );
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

	echo '<div class="wrap"><h1>' . esc_html__( 'Learning reports', 'learning-resources' ) . '</h1>';
	learning_resources_reports_range_picker( $days, 'learning-resources-reports' );

	if ( ! $tracking ) {
		echo '<div class="notice notice-info inline"><p>' . wp_kses_post( sprintf(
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

	echo '<div class="lr-cards">';
	learning_resources_reports_card( __( 'Tutorial views', 'learning-resources' ), $tracking ? number_format_i18n( $by_type['tutorial'] ) : null );
	learning_resources_reports_card( __( 'Workshop page views', 'learning-resources' ), $tracking ? number_format_i18n( $by_type['workshop'] ) : null );
	learning_resources_reports_card( __( 'Insight views', 'learning-resources' ), $tracking ? number_format_i18n( $by_type['post'] ) : null );
	learning_resources_reports_card( __( 'New registrations', 'learning-resources' ), number_format_i18n( learning_resources_reports_registrations_since( $days ) ) );
	learning_resources_reports_card( __( 'On waitlists', 'learning-resources' ), number_format_i18n( $waitlist ), __( 'upcoming and recent workshops', 'learning-resources' ) );
	learning_resources_reports_card( __( 'Attendance', 'learning-resources' ), null === $attend ? null : $attend . '%', __( 'workshops that have run', 'learning-resources' ) );
	echo '</div>';

	if ( $tracking ) {
		$trend = learning_resources_reports_daily( 'view', $days );
		$max   = max( 1, max( $trend ) );
		echo '<div class="lr-card"><span>' . esc_html__( 'Views per day', 'learning-resources' ) . '</span><div class="lr-trend" aria-hidden="true">';
		foreach ( $trend as $day => $total ) {
			printf( '<i style="height:%1$d%%" title="%2$s: %3$d"></i>', (int) round( $total / $max * 100 ), esc_attr( $day ), (int) $total );
		}
		echo '</div></div>';
	}

	// Workshops.
	echo '<h2 class="lr-section">' . esc_html__( 'Workshops', 'learning-resources' ) . '</h2>';
	if ( ! $rows ) {
		echo '<p class="lr-muted">' . esc_html__( 'No upcoming or recent workshops.', 'learning-resources' ) . '</p>';
	} else {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Workshop', 'learning-resources' ) . '</th><th>' . esc_html__( 'Date', 'learning-resources' ) . '</th><th>' . esc_html__( 'Seats', 'learning-resources' ) . '</th><th>' . esc_html__( 'Registered', 'learning-resources' ) . '</th><th>' . esc_html__( 'Waitlist', 'learning-resources' ) . '</th><th>' . esc_html__( 'Attended', 'learning-resources' ) . '</th><th>' . esc_html__( 'No-shows', 'learning-resources' ) . '</th><th>' . esc_html__( 'Full', 'learning-resources' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$link = admin_url( 'admin.php?page=learning-resources-registrations&workshop=' . $row['id'] );
			printf(
				'<tr><td><a href="%1$s"><strong>%2$s</strong></a></td><td>%3$s</td><td>%4$s</td><td>%5$d</td><td>%6$d</td><td>%7$s</td><td>%8$s</td><td>%9$s</td></tr>',
				esc_url( $link ),
				esc_html( $row['title'] ),
				esc_html( learning_resources_workshop_when_text( $row['id'] ) ),
				$row['seats'] ? (int) $row['seats'] : esc_html__( 'No limit', 'learning-resources' ),
				(int) $row['registered'],
				(int) $row['waitlist'],
				$row['past'] ? (int) $row['attended'] : '<span class="lr-muted">' . esc_html__( 'not yet', 'learning-resources' ) . '</span>',
				null === $row['no_shows'] ? '<span class="lr-muted">–</span>' : (int) $row['no_shows'],
				null === $row['fill_rate'] ? '<span class="lr-muted">–</span>' : '<span class="lr-bar" style="width:' . (int) min( 100, $row['fill_rate'] ) * 0.6 . 'px"></span>' . (int) $row['fill_rate'] . '%'
			);
		}
		echo '</tbody></table>';
	}

	// Learning paths.
	echo '<h2 class="lr-section">' . esc_html__( 'Learning paths', 'learning-resources' ) . '</h2>';
	echo '<p class="lr-muted">' . esc_html__( 'How many people go straight on from each lesson to the next one in the Module. The row losing the most people is highlighted.', 'learning-resources' ) . '</p>';
	if ( ! $tracking ) {
		echo '<p class="lr-muted">' . esc_html__( 'Turn on page statistics to see learning-path progress.', 'learning-resources' ) . '</p>';
	} else {
		$funnels = learning_resources_reports_path_funnels( $days );
		if ( ! $funnels ) {
			echo '<p class="lr-muted">' . esc_html__( 'No Modules with two or more published tutorials yet.', 'learning-resources' ) . '</p>';
		}
		foreach ( $funnels as $funnel ) {
			echo '<h3>' . esc_html( $funnel['name'] ) . '</h3><table class="widefat striped"><thead><tr><th>#</th><th>' . esc_html__( 'Lesson', 'learning-resources' ) . '</th><th>' . esc_html__( 'Views', 'learning-resources' ) . '</th><th>' . esc_html__( 'Went on to the next lesson', 'learning-resources' ) . '</th><th>' . esc_html__( 'Left the path here', 'learning-resources' ) . '</th></tr></thead><tbody>';
			foreach ( $funnel['steps'] as $i => $step ) {
				printf(
					'<tr%1$s><td>%2$d</td><td><a href="%3$s">%4$s</a></td><td>%5$d</td><td>%6$s</td><td>%7$s</td></tr>',
					$step['biggest_drop'] ? ' class="lr-drop"' : '',
					(int) $i + 1,
					esc_url( get_edit_post_link( $step['id'] ) ),
					esc_html( $step['title'] ),
					(int) $step['views'],
					null === $step['continued'] ? '<span class="lr-muted">' . esc_html__( 'last lesson', 'learning-resources' ) . '</span>' : (int) $step['continued'] . ( null === $step['continue_rate'] ? '' : ' (' . (int) $step['continue_rate'] . '%)' ),
					null === $step['left'] ? '<span class="lr-muted">–</span>' : (int) $step['left']
				);
			}
			echo '</tbody></table>';
		}
	}

	// Most viewed.
	if ( $tracking ) {
		arsort( $views );
		echo '<h2 class="lr-section">' . esc_html__( 'Most viewed', 'learning-resources' ) . '</h2>';
		if ( ! $views ) {
			echo '<p class="lr-muted">' . esc_html__( 'No views counted yet in this period.', 'learning-resources' ) . '</p>';
		} else {
			$top = max( 1, reset( $views ) );
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'learning-resources' ) . '</th><th>' . esc_html__( 'Type', 'learning-resources' ) . '</th><th>' . esc_html__( 'Views', 'learning-resources' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $views, 0, 15, true ) as $id => $total ) {
				$type = get_post_type_object( get_post_type( $id ) );
				printf( '<tr><td><a href="%1$s">%2$s</a></td><td>%3$s</td><td><span class="lr-bar" style="width:%4$dpx"></span>%5$d</td></tr>', esc_url( get_permalink( $id ) ), esc_html( get_the_title( $id ) ), esc_html( $type ? $type->labels->singular_name : '' ), (int) round( $total / $top * 120 ), (int) $total );
			}
			echo '</tbody></table>';
		}
	}

	// Intelligent Code Assistant, when installed: in-lesson engagement lives there, so show it rather than tracking it twice.
	echo '<h2 class="lr-section">' . esc_html__( 'Inside lessons', 'learning-resources' ) . '</h2>';
	if ( function_exists( 'intelligent_code_assistant_get_event_totals' ) && function_exists( 'intelligent_code_assistant_get_insights_range' ) ) {
		$range  = intelligent_code_assistant_get_insights_range();
		$totals = (array) intelligent_code_assistant_get_event_totals( $range );
		$get    = function ( $key ) use ( $totals ) { return number_format_i18n( isset( $totals[ $key ] ) ? (int) $totals[ $key ] : 0 ); };
		echo '<div class="lr-cards">';
		learning_resources_reports_card( __( 'Code interactions', 'learning-resources' ), $get( 'total_interactions' ) );
		learning_resources_reports_card( __( 'Explanations', 'learning-resources' ), $get( 'explain_code' ) );
		learning_resources_reports_card( __( 'Questions asked', 'learning-resources' ), $get( 'ask_question' ) );
		learning_resources_reports_card( __( 'Marked complete', 'learning-resources' ), $get( 'mark_complete' ) );
		echo '</div><p>' . wp_kses_post( sprintf(
			/* translators: %s: Reader Insights URL */
			__( 'From Intelligent Code Assistant. For friction points, content gaps and recommendations, see <a href="%s">Reader Insights</a>.', 'learning-resources' ),
			esc_url( admin_url( 'admin.php?page=intelligent-code-assistant-reader-insights' ) )
		) ) . '</p>';
	} else {
		echo '<p class="lr-muted">' . esc_html__( 'Install the Intelligent Code Assistant plugin to see how readers use code examples inside lessons: explanations, questions, completions and content gaps.', 'learning-resources' ) . '</p>';
	}
	echo '</div>';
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

	echo '<div class="wrap"><h1>' . esc_html__( 'Workshop registrations', 'learning-resources' ) . '</h1>';
	if ( isset( $_GET['lr_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'learning-resources' ) . '</p></div>';
	}
	if ( ! $workshops ) {
		echo '<p>' . esc_html__( 'There are no workshops yet.', 'learning-resources' ) . '</p></div>';
		return;
	}

	echo '<form method="get"><input type="hidden" name="page" value="learning-resources-registrations"><label>' . esc_html__( 'Workshop', 'learning-resources' ) . ' <select name="workshop" onchange="this.form.submit()">';
	foreach ( $workshops as $workshop ) {
		$start = (string) get_post_meta( $workshop->ID, 'workshop_start', true );
		printf( '<option value="%1$d" %2$s>%3$s%4$s</option>', (int) $workshop->ID, selected( $selected, $workshop->ID, false ), esc_html( get_the_title( $workshop ) ), $start ? esc_html( ' (' . substr( $start, 0, 10 ) . ')' ) : '' );
	}
	echo '</select></label> <noscript><button class="button">' . esc_html__( 'Show', 'learning-resources' ) . '</button></noscript></form>';

	$row  = learning_resources_reports_workshop_row( get_post( $selected ) );
	$list = learning_resources_get_registrations( $selected );
	echo '<div class="lr-cards">';
	learning_resources_reports_card( __( 'Registered', 'learning-resources' ), $row['registered'], $row['seats'] ? sprintf( /* translators: %d: seats */ __( 'of %d seats', 'learning-resources' ), $row['seats'] ) : __( 'no seat limit', 'learning-resources' ) );
	learning_resources_reports_card( __( 'Waitlist', 'learning-resources' ), $row['waitlist'] );
	learning_resources_reports_card( __( 'Attended', 'learning-resources' ), $row['past'] ? $row['attended'] : null, $row['past'] ? '' : __( 'tick people off on the day', 'learning-resources' ) );
	learning_resources_reports_card( __( 'Cancelled', 'learning-resources' ), $row['cancelled'] );
	echo '</div>';

	$csv = wp_nonce_url( admin_url( 'admin-post.php?action=learning_resources_registrations_csv&workshop=' . $selected ), 'lr_registrations_csv_' . $selected );
	printf( '<p><a class="button" href="%1$s">%2$s</a> <a class="button-link" href="%3$s">%4$s</a></p>', esc_url( $csv ), esc_html__( 'Download CSV', 'learning-resources' ), esc_url( get_permalink( $selected ) ), esc_html__( 'View workshop page', 'learning-resources' ) );

	if ( ! $list ) {
		echo '<p class="lr-muted">' . esc_html__( 'No registrations yet. Add the Workshop Registration block to the workshop page (the Code Crafted theme includes it) so people can sign up.', 'learning-resources' ) . '</p></div>';
		return;
	}

	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Name', 'learning-resources' ) . '</th><th>' . esc_html__( 'Email', 'learning-resources' ) . '</th><th>' . esc_html__( 'Status', 'learning-resources' ) . '</th><th>' . esc_html__( 'Registered', 'learning-resources' ) . '</th><th>' . esc_html__( 'Came from', 'learning-resources' ) . '</th><th>' . esc_html__( 'Attended', 'learning-resources' ) . '</th><th></th></tr></thead><tbody>';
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
			'<tr><td>%1$s</td><td>%2$s</td><td class="lr-status-%3$s">%4$s</td><td>%5$s</td><td>%6$s</td><td>%7$s</td><td>%8$s</td></tr>',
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
	echo '</tbody></table><p class="lr-muted">' . esc_html__( 'Cancelling someone who holds a seat gives it to the first person on the waitlist and emails them. Names and emails are removed automatically after the retention period set in Settings > Learning Resources.', 'learning-resources' ) . '</p></div>';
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
