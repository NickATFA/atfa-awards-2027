<?php
/**
 * The weekend dashboard: one staff page at /weekend-dashboard/ for the whole ATFA Flooring Industry Weekend 2027, in
 * the same look as the Monday Brief and Member Changes pages.
 *
 * - Expo stands: every stand on the plan (data/expo-stands.json, written by expo/build.py from geometry.json) with its
 *   status from the stand sheet's published Website tab (the same data the floor plan uses): sold, on hold or for sale,
 *   and what that is worth at the stand prices.
 * - Awards: entries from Awards entries (counts, categories, checks, latest), and the season dates.
 * - Category sponsors: the statuses on the Awards sponsorship screen, logos, open requests, and the Principal Partner.
 * - Ladies Breakfast: seats reserved and sponsor enquiries.
 * - Dinner tickets and paid or unpaid: shown as not connected yet. Stand payments are on the sheet's private Master tab,
 *   sponsorship payments in EPOXY and Xero, and dinner tickets aren't on sale; each needs a source before it can show.
 *
 * The page is private and for staff only (atfa_awards_is_staff(): Editors, Administrators and the ATFA Staff role).
 * Logged-out visitors are sent to the login screen, other logins to the home page.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ATFA_WD_SLUG', 'weekend-dashboard' );

function atfa_wd_page_id() {
	$pages = get_option( 'atfa_awards_pages' );
	$id    = ( is_array( $pages ) && ! empty( $pages['dashboard'] ) ) ? (int) $pages['dashboard'] : 0;
	return ( $id && 'page' === get_post_type( $id ) ) ? $id : 0;
}

function atfa_wd_page_url() {
	global $wp_rewrite;
	$id = atfa_wd_page_id();
	if ( $id && $wp_rewrite && $wp_rewrite->using_permalinks() ) {
		return home_url( user_trailingslashit( get_page_uri( $id ), 'page' ) );
	}
	return $id ? home_url( '?page_id=' . $id ) : home_url( '/' . ATFA_WD_SLUG . '/' );
}

/**
 * Makes the page the first time this version runs: /weekend-dashboard/, private, on the blank canvas template.
 */
function atfa_wd_ensure_page() {
	if ( get_option( 'atfa_wd_page_checked' ) === ATFA_AWARDS_VERSION ) {
		return;
	}
	$pages = get_option( 'atfa_awards_pages' );
	$pages = is_array( $pages ) ? $pages : array();
	$id    = atfa_wd_page_id();
	if ( $id && 'trash' === get_post_status( $id ) ) {
		$id = 0;
	}
	if ( ! $id ) {
		$found = get_posts( array(
			'post_type'   => 'page',
			'post_status' => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'meta_key'    => '_atfa_awards_page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'  => 'dashboard', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'numberposts' => 1,
			'fields'      => 'ids',
		) );
		$id = $found ? (int) $found[0] : 0;
	}
	if ( ! $id ) {
		$id = wp_insert_post( array(
			'post_type'      => 'page',
			'post_title'     => 'Weekend 2027 dashboard',
			'post_name'      => ATFA_WD_SLUG,
			'post_status'    => 'private',
			'post_content'   => '[atfa_weekend_dashboard]',
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
			'meta_input'     => array( '_atfa_awards_page' => 'dashboard' ),
		), true );
		if ( is_wp_error( $id ) || ! $id ) {
			return;
		}
	}
	update_post_meta( $id, '_wp_page_template', 'atfa-awards-blank.php' );
	$pages['dashboard'] = (int) $id;
	update_option( 'atfa_awards_pages', $pages );
	update_option( 'atfa_wd_page_checked', ATFA_AWARDS_VERSION );
}
add_action( 'init', 'atfa_wd_ensure_page', 20 );

function atfa_wd_is_page() {
	$id = atfa_wd_page_id();
	return $id && is_page( $id );
}

/**
 * Staff only. Logged out: the login screen, then back here. Anyone else: the home page. Never cached.
 */
function atfa_wd_gate() {
	global $wp;
	if ( is_admin() ) {
		return;
	}
	$id   = atfa_wd_page_id();
	$path = trim( (string) ( isset( $wp->request ) ? $wp->request : '' ), '/' );
	$here = ( $id && is_page( $id ) ) || ( is_404() && ATFA_WD_SLUG === $path );
	if ( ! $here ) {
		return;
	}
	nocache_headers();
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( wp_login_url( atfa_wd_page_url() ), 302 );
		exit;
	}
	if ( ! atfa_awards_is_staff() ) {
		wp_safe_redirect( home_url( '/' ), 302 );
		exit;
	}
	// "Refresh" asks the stand sheet straight away instead of waiting for the two-minute copy.
	if ( isset( $_GET['refresh'] ) && function_exists( 'atfa_expo27_get_data' ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['refresh'] ) ), 'atfa_wd_refresh' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		atfa_expo27_get_data( true );
		wp_safe_redirect( atfa_wd_page_url() );
		exit;
	}
}
add_action( 'template_redirect', 'atfa_wd_gate', 4 );

// Never in search results, even if the page is published by mistake.
add_filter( 'wp_robots', function ( $robots ) {
	if ( atfa_wd_is_page() ) {
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
	}
	return $robots;
} );

// Public Sans for the figures, as on the Monday Brief. The other two fonts come from the template.
add_action( 'wp_head', function () {
	if ( atfa_wd_is_page() ) {
		echo '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700;800&display=swap">' . "\n";
	}
}, 2 );

add_shortcode( 'atfa_weekend_dashboard', function () {
	if ( ! atfa_awards_is_staff() ) {
		return '';
	}
	ob_start();
	include ATFA_AWARDS_DIR . 'views/dashboard.php';
	return ob_get_clean();
} );

/**
 * A "Weekend dashboard" link in the toolbar for staff, on the site and in wp-admin.
 */
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( ! atfa_awards_is_staff() || ! atfa_wd_page_id() ) {
		return;
	}
	$bar->add_node( array(
		'id'    => 'atfa-weekend-dashboard',
		'title' => 'Weekend dashboard',
		'href'  => atfa_wd_page_url(),
	) );
}, 90 );

/* ---------------------------------------------------------------------------
 * The figures
 * ------------------------------------------------------------------------ */

function atfa_wd_money( $n ) {
	return '$' . number_format( (float) $n );
}

/**
 * Days from today (Sydney) to a Y-m-d date: positive ahead, 0 today, negative past.
 */
function atfa_wd_days( $ymd ) {
	$tz    = new DateTimeZone( 'Australia/Sydney' );
	$today = new DateTime( 'today', $tz );
	$then  = DateTime::createFromFormat( '!Y-m-d', substr( (string) $ymd, 0, 10 ), $tz );
	if ( ! $then ) {
		return null;
	}
	return (int) $today->diff( $then )->format( '%r%a' );
}

/**
 * Every stand on the plan with its status from the stand sheet. Stand payments are on the sheet's private Master tab,
 * which the site doesn't read, so there is no paid column yet.
 */
function atfa_wd_stands() {
	$file = ATFA_AWARDS_DIR . 'data/expo-stands.json';
	$plan = file_exists( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$plan = is_array( $plan ) ? $plan : array( 'layout' => '', 'sizes' => array(), 'stands' => array() );
	$data = function_exists( 'atfa_expo27_get_data' ) ? atfa_expo27_get_data() : array( 'ok' => false, 'source' => 'none', 'updated' => null, 'stands' => array() );
	$norm = function ( $id ) {
		return preg_replace( '/^([A-Z]*)0*(\d)/', '$1$2', strtoupper( (string) $id ) );
	};
	$sheet = array();
	foreach ( (array) $data['stands'] as $row ) {
		if ( ! empty( $row['id'] ) ) {
			$sheet[ $norm( $row['id'] ) ] = $row;
		}
	}
	$out    = array();
	$counts = array( 'sold' => 0, 'hold' => 0, 'available' => 0 );
	$value  = array( 'sold' => 0, 'hold' => 0, 'available' => 0 );
	$sizes  = array();
	foreach ( (array) $plan['stands'] as $s ) {
		$row    = isset( $sheet[ $norm( $s['id'] ) ] ) ? $sheet[ $norm( $s['id'] ) ] : null;
		$status = $row ? $row['status'] : 'available';
		$status = isset( $counts[ $status ] ) ? $status : 'available';
		$label  = isset( $plan['sizes'][ $s['size'] ]['label'] ) ? $plan['sizes'][ $s['size'] ]['label'] : $s['size'];
		$out[]  = array(
			'id'     => $s['id'],
			'size'   => $s['size'],
			'label'  => $label,
			'price'  => (int) $s['price'],
			'status' => $status,
			'name'   => $row && ! empty( $row['name'] ) ? $row['name'] : '',
		);
		$counts[ $status ]++;
		$value[ $status ] += (int) $s['price'];
		if ( ! isset( $sizes[ $s['size'] ] ) ) {
			$sizes[ $s['size'] ] = array( 'label' => $label, 'price' => (int) $s['price'], 'sold' => 0, 'hold' => 0, 'available' => 0, 'total' => 0 );
		}
		$sizes[ $s['size'] ][ $status ]++;
		$sizes[ $s['size'] ]['total']++;
	}
	// Stand numbers on the sheet that aren't on the plan (a typo, or an old number).
	$plan_ids = array();
	foreach ( $out as $s ) {
		$plan_ids[ $norm( $s['id'] ) ] = true;
	}
	$stray = array();
	foreach ( $sheet as $k => $row ) {
		if ( ! isset( $plan_ids[ $k ] ) && 'available' !== $row['status'] ) {
			$stray[] = $row['id'];
		}
	}
	// Smallest and cheapest first.
	uasort( $sizes, function ( $a, $b ) {
		return $a['price'] !== $b['price'] ? $a['price'] - $b['price'] : $b['total'] - $a['total'];
	} );
	return array(
		'ok'      => ! empty( $data['ok'] ),
		'source'  => isset( $data['source'] ) ? $data['source'] : 'none',
		'updated' => isset( $data['updated'] ) ? $data['updated'] : null,
		'layout'  => isset( $plan['layout'] ) ? $plan['layout'] : '',
		'stands'  => $out,
		'total'   => count( $out ),
		'counts'  => $counts,
		'value'   => $value,
		'sizes'   => $sizes,
		'stray'   => $stray,
		'sheet'   => function_exists( 'atfa_expo27_settings' ) ? atfa_expo27_settings()['sheet_url'] : '',
	);
}

/**
 * Awards entries: real entries only (staff tests are counted on their own).
 */
function atfa_wd_awards() {
	$out = array( 'ok' => function_exists( 'atfa_ae_all' ) );
	if ( ! $out['ok'] ) {
		return $out;
	}
	$all     = atfa_ae_all();
	$cats    = atfa_ae_cats();
	$in      = array();
	$drafts  = 0;
	$tests   = 0;
	$wd      = 0;
	$biz     = array();
	$review  = array();
	$news    = 0;
	$by      = array();
	$byst    = array( 'member' => 0, 'panel' => 0, 'excellence' => 0 );
	foreach ( $all as $e ) {
		if ( $e['test'] ) {
			$tests++;
			continue;
		}
		if ( 'draft' === $e['state'] ) {
			$drafts++;
			continue;
		}
		if ( 'withdrawn' === $e['state'] || 'rejected' === $e['state'] ) {
			$wd++;
			continue;
		}
		$in[] = $e;
		$by[ $e['cat'] ] = isset( $by[ $e['cat'] ] ) ? $by[ $e['cat'] ] + 1 : 1;
		if ( isset( $byst[ $e['stream'] ] ) ) {
			$byst[ $e['stream'] ]++;
		}
		$bk         = atfa_ae_biz_key( $e['member'] ) ? atfa_ae_biz_key( $e['member'] ) : $e['key'];
		$biz[ $bk ] = true;
		if ( ! empty( $e['fields']['newcomers'] ) ) {
			$news++;
		}
		foreach ( $e['flags'] as $fl ) {
			if ( 'warn' === $fl['level'] ) {
				$review[] = array( 'entry' => $e, 'flag' => $fl['text'] );
				break;
			}
		}
	}
	usort( $in, function ( $a, $b ) {
		return $b['submitted'] - $a['submitted'];
	} );
	$cfg   = atfa_ae_config();
	$rows  = array();
	foreach ( $cats as $c ) {
		$rows[] = array( 'key' => $c['key'], 'name' => $c['short'], 'stream' => $c['stream'], 'n' => isset( $by[ $c['key'] ] ) ? $by[ $c['key'] ] : 0 );
	}
	return array(
		'ok'        => true,
		'entries'   => count( $in ),
		'drafts'    => $drafts,
		'tests'     => $tests,
		'withdrawn' => $wd,
		'business'  => count( $biz ),
		'review'    => $review,
		'newcomers' => $news,
		'streams'   => $byst,
		'cats'      => $rows,
		'latest'    => array_slice( $in, 0, 6 ),
		'phase'     => atfa_ae_phase(),
		'open'      => atfa_ae_when( 'open' ),
		'close'     => atfa_ae_when( 'close' ),
		'open_days' => atfa_wd_days( substr( $cfg['open'], 0, 10 ) ),
		'close_days' => atfa_wd_days( substr( $cfg['close'], 0, 10 ) ),
		'page_live' => function_exists( 'atfa_ae_is_public' ) && atfa_ae_is_public(),
		'admin'     => admin_url( 'admin.php?page=atfa-entries' ),
	);
}

/**
 * Category sponsors (Awards sponsorship > Categories), their logos, open requests, and the Principal Partner.
 */
function atfa_wd_sponsors() {
	if ( ! function_exists( 'atfa_aws_statuses' ) ) {
		return array( 'ok' => false );
	}
	$offer    = atfa_aws_offer();
	$price    = (float) $offer['price'];
	$cats     = atfa_aws_categories();
	$statuses = atfa_aws_statuses();
	$logos    = atfa_aws_logos();
	$rows     = array();
	$counts   = array( 'taken' => 0, 'hold' => 0, 'available' => 0 );
	$streams  = array();
	$logo_in  = 0;
	$companies = array();
	$short    = function_exists( 'atfa_ae_config' ) ? (array) atfa_ae_config()['short'] : array();
	foreach ( $cats as $key => $c ) {
		$s    = isset( $statuses[ $key ] ) ? $statuses[ $key ] : array( 'status' => 'available', 'sponsor' => '' );
		$lk   = '' !== $s['sponsor'] ? atfa_aws_logo_key( $s['sponsor'] ) : '';
		$logo = '' !== $lk && ! empty( $logos[ $lk ]['id'] );
		$partner = ! empty( $c['partner'] );
		$rows[] = array(
			'key'     => $key,
			'name'    => isset( $short[ $key ] ) ? $short[ $key ] : $c['name'],
			'stream'  => $c['stream'],
			'status'  => $s['status'],
			'sponsor' => $s['sponsor'],
			'logo'    => $logo,
			'live'    => $logo && ! empty( $logos[ $lk ]['public'] ),
			'partner' => $partner,
		);
		$counts[ $s['status'] ] = isset( $counts[ $s['status'] ] ) ? $counts[ $s['status'] ] + 1 : 1;
		if ( ! isset( $streams[ $c['stream'] ] ) ) {
			$streams[ $c['stream'] ] = array( 'total' => 0, 'taken' => 0 );
		}
		$streams[ $c['stream'] ]['total']++;
		$streams[ $c['stream'] ]['taken'] += 'taken' === $s['status'] ? 1 : 0;
		if ( 'taken' === $s['status'] ) {
			$logo_in += $logo ? 1 : 0;
			if ( '' !== $s['sponsor'] ) {
				$companies[ strtolower( $s['sponsor'] ) ] = true;
			}
		}
	}
	// Requests still waiting to be confirmed or released.
	$open = array();
	foreach ( get_posts( array( 'post_type' => ATFA_AWS_REQUEST, 'post_status' => 'private', 'numberposts' => 100, 'orderby' => 'date', 'order' => 'DESC' ) ) as $r ) {
		if ( get_post_meta( $r->ID, 'test', true ) || ! in_array( get_post_meta( $r->ID, 'state', true ), array( '', 'new' ), true ) ) {
			continue;
		}
		$names = array();
		foreach ( (array) get_post_meta( $r->ID, 'categories', true ) as $k ) {
			if ( is_string( $k ) && isset( $cats[ $k ] ) ) {
				$names[] = $cats[ $k ]['name'];
			}
		}
		$open[] = array( 'company' => (string) get_post_meta( $r->ID, 'company', true ), 'cats' => $names, 'when' => strtotime( $r->post_date_gmt . ' UTC' ) );
	}
	$pfile   = ATFA_AWARDS_DIR . 'data/partner.php';
	$partner = file_exists( $pfile ) ? include $pfile : null;
	return array(
		'ok'        => true,
		'rows'      => $rows,
		'total'     => count( $rows ),
		'counts'    => $counts,
		'streams'   => $streams,
		'value'     => $counts['taken'] * $price,
		'price'     => $price,
		'price_txt' => atfa_aws_price(),
		'logos'     => $logo_in,
		'companies' => count( $companies ),
		'open'      => $open,
		'partner'   => is_array( $partner ) && ! empty( $partner['name'] ) ? array( 'name' => $partner['name'], 'role' => $partner['role'], 'public' => ! empty( $partner['public'] ) ) : null,
		'admin'     => admin_url( 'admin.php?page=atfa-aws&tab=categories' ),
	);
}

/**
 * Ladies Breakfast: seats reserved (tests left out) against the places, and the sponsor enquiries.
 */
function atfa_wd_breakfast() {
	if ( ! function_exists( 'atfa_bk_info' ) ) {
		return array( 'ok' => false );
	}
	$info  = atfa_bk_info();
	$rsvps = array();
	$seats = 0;
	foreach ( get_posts( array( 'post_type' => ATFA_BK_RSVP, 'post_status' => 'private', 'numberposts' => -1, 'orderby' => 'date', 'order' => 'DESC' ) ) as $p ) {
		if ( '1' === (string) get_post_meta( $p->ID, 'test', true ) ) {
			continue;
		}
		$n       = max( 1, (int) get_post_meta( $p->ID, 'seats', true ) );
		$seats  += $n;
		$rsvps[] = array(
			'name'     => (string) get_post_meta( $p->ID, 'name', true ),
			'business' => (string) get_post_meta( $p->ID, 'business', true ),
			'guest'    => (string) get_post_meta( $p->ID, 'guest', true ),
			'seats'    => $n,
			'when'     => strtotime( $p->post_date_gmt . ' UTC' ),
		);
	}
	$enq = array();
	foreach ( get_posts( array( 'post_type' => ATFA_BK_SPONSOR, 'post_status' => 'private', 'numberposts' => 50, 'orderby' => 'date', 'order' => 'DESC' ) ) as $p ) {
		if ( '1' === (string) get_post_meta( $p->ID, 'test', true ) ) {
			continue;
		}
		$enq[] = array(
			'business' => (string) get_post_meta( $p->ID, 'business', true ),
			'tier'     => function_exists( 'atfa_bk_tier_label' ) ? atfa_bk_tier_label( (string) get_post_meta( $p->ID, 'tier', true ) ) : (string) get_post_meta( $p->ID, 'tier', true ),
			'when'     => strtotime( $p->post_date_gmt . ' UTC' ),
		);
	}
	return array(
		'ok'        => true,
		'seats'     => $seats,
		'places'    => (int) $info['places'],
		'rsvps'     => $rsvps,
		'enquiries' => $enq,
		'sponsors'  => ( $info['sponsors']['gold'] ? 1 : 0 ) + count( $info['sponsors']['silver'] ),
		'published' => function_exists( 'atfa_bk_is_public' ) && atfa_bk_is_public(),
		'admin'     => admin_url( 'edit.php?post_type=' . ATFA_BK_RSVP ),
	);
}

/**
 * The road to the weekend, with days to go. The awards dates are the proposed season dates on the entries page; the
 * weekend's events come from data/weekend.php (the breakfast's venue from data/breakfast.php), so they stay in step.
 */
function atfa_wd_dates() {
	$cfg   = function_exists( 'atfa_ae_config' ) ? atfa_ae_config() : array( 'open' => '2027-02-01', 'close' => '2027-03-31' );
	$dates = array(
		array( 'date' => substr( $cfg['open'], 0, 10 ), 'title' => 'Awards entries open', 'what' => 'The entry form opens to members.' ),
		array( 'date' => substr( $cfg['close'], 0, 10 ), 'title' => 'Entries close', 'what' => '11:59 pm. ATFA then checks every entry (1 to 9 April).' ),
		array( 'date' => '2027-04-12', 'title' => 'Member voting opens', 'what' => 'To 2 May. The expert panel judges at the same time.' ),
		array( 'date' => '2027-05-05', 'title' => 'Finalists announced', 'what' => 'Top three in every project category.' ),
	);
	$events = function_exists( 'atfa_wk_info' ) ? (array) atfa_wk_info()['events'] : array();
	foreach ( $events as $key => $ev ) {
		if ( empty( $ev['date'] ) || empty( $ev['title'] ) ) {
			continue;
		}
		$venue = isset( $ev['venue'] ) ? (string) $ev['venue'] : '';
		if ( 'breakfast' === $key && function_exists( 'atfa_bk_info' ) ) {
			$v     = atfa_bk_info()['venue'];
			$venue = '' !== $v['name'] ? $v['name'] . ( $v['confirmed'] ? '' : ' (venue to be confirmed)' ) : '';
		}
		$bits = array_filter( array( isset( $ev['part'] ) ? $ev['part'] : '', $venue ) );
		$dates[] = array(
			'date'  => $ev['date'],
			'title' => $ev['title'],
			'what'  => ( isset( $ev['confirmed'] ) && ! $ev['confirmed'] ? 'Proposed. ' : '' ) . implode( ', ', $bits ) . '.',
		);
	}
	// By date, keeping the order above for the same day (usort isn't stable before PHP 8).
	foreach ( $dates as $i => &$d ) {
		$d['i'] = $i;
	}
	unset( $d );
	usort( $dates, function ( $a, $b ) {
		$c = strcmp( $a['date'], $b['date'] );
		return $c ? $c : $a['i'] - $b['i'];
	} );
	foreach ( $dates as &$d ) {
		$d['days'] = atfa_wd_days( $d['date'] );
	}
	unset( $d );
	return $dates;
}

/**
 * The heads-up: a few plain sentences on where everything stands, written from the figures.
 */
function atfa_wd_heads_up( $st, $aw, $sp, $bk ) {
	$lines = array();
	$days  = atfa_wd_days( '2027-05-21' );
	if ( $st['total'] ) {
		$left    = $st['value']['hold'] + $st['value']['available'];
		$lines[] = sprintf(
			'%d of %d Expo stands sold (%s excl. GST), %d on hold and %d for sale%s.',
			$st['counts']['sold'], $st['total'], atfa_wd_money( $st['value']['sold'] ), $st['counts']['hold'], $st['counts']['available'],
			$left ? ': ' . atfa_wd_money( $left ) . ' still to sell' : ''
		);
	}
	if ( ! empty( $aw['ok'] ) ) {
		if ( 'before' === $aw['phase'] ) {
			$lines[] = 'Awards entries open in ' . (int) $aw['open_days'] . ' day' . ( 1 === (int) $aw['open_days'] ? '' : 's' ) . ( $aw['tests'] ? ' (' . $aw['tests'] . ' staff test entr' . ( 1 === $aw['tests'] ? 'y' : 'ies' ) . ' so far)' : '' ) . '.';
		} elseif ( 'open' === $aw['phase'] ) {
			$lines[] = $aw['entries'] . ' awards entr' . ( 1 === $aw['entries'] ? 'y' : 'ies' ) . ' from ' . $aw['business'] . ' business' . ( 1 === $aw['business'] ? '' : 'es' ) . ', with ' . (int) $aw['close_days'] . ' days to go' . ( $aw['drafts'] ? ' and ' . $aw['drafts'] . ' drafts not submitted yet' : '' ) . ( $aw['review'] ? '. ' . count( $aw['review'] ) . ' need a look' : '' ) . '.';
		} else {
			$lines[] = 'Entries have closed: ' . $aw['entries'] . ' entries from ' . $aw['business'] . ' businesses' . ( $aw['review'] ? ', ' . count( $aw['review'] ) . ' still need a look' : '' ) . '.';
		}
	}
	if ( ! empty( $sp['ok'] ) ) {
		$missing = $sp['counts']['taken'] - $sp['logos'];
		$lines[] = sprintf(
			'%d of %d award categories sponsored (%s), %d on hold%s.',
			$sp['counts']['taken'], $sp['total'], atfa_wd_money( $sp['value'] ) . ' inc GST', $sp['counts']['hold'],
			$missing > 0 ? ' and ' . $missing . ' logo' . ( 1 === $missing ? '' : 's' ) . ' still to come' : ''
		);
	}
	if ( ! empty( $bk['ok'] ) ) {
		$lines[] = 'Ladies Breakfast: ' . $bk['seats'] . ' of ' . $bk['places'] . ' seats reserved' . ( $bk['published'] ? '' : ' (the page is still private)' ) . '.';
	}
	if ( null !== $days && $days > 0 ) {
		$lines[] = 'The Expo is ' . $days . ' days away, on Friday 21 May 2027.';
	}
	return $lines;
}
