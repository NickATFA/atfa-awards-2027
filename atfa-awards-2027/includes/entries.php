<?php
/**
 * Awards entries: the entry form at /awards/enter/ and everything behind it.
 *
 * - The page is made the first time this version runs, private (staff only) on the blank canvas template with the
 *   [atfa_awards_enter] shortcode, as a child of the /awards/ page. Publish it in wp-admin when entries go live. While
 *   it is private, anyone else who goes to its address is sent to the awards page.
 * - Who can enter: any login at a current financial member business (Nick, 4 Dec 2026). Member details come from the
 *   My Membership portal (/wp-json/atfa-portal/v1/me, the same data the app uses), so the form always matches what
 *   members see on My Membership. Entries count against the membership (its member number), so the three-per-category
 *   limit is shared by everyone at the business.
 * - Staff logins can use the form at any time. Their entries are tests: numbered TEST-…, emailed to them only, and left
 *   out of the counts and exports unless asked for.
 * - Entries are kept as private "atfa_entry" posts; photos and supporting files go in uploads/atfa-awards-2027/entries/
 *   (one folder per entry with a random name, kept out of the Media Library). Photos arrive already shrunk by the
 *   member's browser (3000 px, JPEG) and the site makes 1600 px and 480 px copies for voting and the staff list.
 * - REST: /wp-json/atfa-awards/v1/entries/… (logged in, with the page's nonce).
 * - The staff screen is under Awards entries in wp-admin (includes/entries-admin.php).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ATFA_AE_CPT', 'atfa_entry' );
define( 'ATFA_AE_SLUG', 'enter' );
define( 'ATFA_AE_TZ', 'Australia/Sydney' );

/* ---------------------------------------------------------------------------
 * Settings and categories
 * ------------------------------------------------------------------------ */

/**
 * data/entries.php with every key present, and the wp-admin settings (Awards entries > Settings) on top.
 */
function atfa_ae_config() {
	static $cfg = null;
	if ( null !== $cfg ) {
		return $cfg;
	}
	$file = ATFA_AWARDS_DIR . 'data/entries.php';
	$cfg  = file_exists( $file ) ? include $file : array();
	$cfg  = array_merge( array(
		'open'         => '2027-02-01 00:00',
		'close'        => '2027-03-31 23:59',
		'period_from'  => '',
		'period_to'    => '',
		'per_category' => 3,
		'notify'       => 'nick@atfa.com.au',
		'reply_to'     => 'admin@atfa.com.au',
		'terms_url'    => 'https://www.atfa.com.au/terms-conditions/',
		'photos'       => array(),
		'files'        => array(),
		'codes'        => array(),
		'year'         => '27',
		'short'        => array(),
		'nominee'      => array(),
		'school_words' => array(),
	), is_array( $cfg ) ? $cfg : array() );
	$saved = get_option( 'atfa_ae_settings' );
	if ( is_array( $saved ) ) {
		foreach ( array( 'open', 'close', 'period_from', 'period_to', 'notify', 'terms_url' ) as $k ) {
			if ( isset( $saved[ $k ] ) && '' !== trim( (string) $saved[ $k ] ) ) {
				$cfg[ $k ] = trim( (string) $saved[ $k ] );
			} elseif ( isset( $saved[ $k ] ) && in_array( $k, array( 'period_from', 'period_to' ), true ) ) {
				$cfg[ $k ] = '';
			}
		}
	}
	$cfg['photos'] = array_merge( array( 'member' => array( 'min' => 5, 'max' => 10 ), 'panel' => array( 'min' => 8, 'max' => 15 ) ), (array) $cfg['photos'] );
	$cfg['files']  = array_merge( array( 'min' => 1, 'max' => 10, 'mb' => 20 ), (array) $cfg['files'] );
	$cfg['per_category'] = max( 1, (int) $cfg['per_category'] );
	return $cfg;
}

/**
 * A Sydney date and time from the settings ('2027-03-31 23:59' or '2027-03-31') as a timestamp, or 0.
 */
function atfa_ae_ts( $value, $end_of_day = false ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return 0;
	}
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		$value .= $end_of_day ? ' 23:59:59' : ' 00:00:00';
	}
	try {
		$d = new DateTime( $value, new DateTimeZone( ATFA_AE_TZ ) );
	} catch ( Exception $e ) {
		return 0;
	}
	return $d->getTimestamp();
}

/**
 * A timestamp as Sydney time, in a PHP date format.
 */
function atfa_ae_date( $format, $ts ) {
	$d = new DateTime( '@' . (int) $ts );
	$d->setTimezone( new DateTimeZone( ATFA_AE_TZ ) );
	return $d->format( $format );
}

/**
 * Where the season is for members: 'before' entries open, 'open', or 'closed'.
 */
function atfa_ae_phase() {
	$cfg   = atfa_ae_config();
	$now   = time();
	$open  = atfa_ae_ts( $cfg['open'] );
	$close = atfa_ae_ts( $cfg['close'] );
	if ( $open && $now < $open ) {
		return 'before';
	}
	if ( $close && $now > $close ) {
		return 'closed';
	}
	return 'open';
}

/**
 * "Wednesday 31 March 2027, 11:59 pm AEDT": the close (or open) date for the page and the emails.
 */
function atfa_ae_when( $which ) {
	$ts = atfa_ae_ts( atfa_ae_config()[ $which ] );
	if ( ! $ts ) {
		return '';
	}
	$time = atfa_ae_date( 'g:i a', $ts );
	return atfa_ae_date( 'l j F Y', $ts ) . ( '12:00 am' === $time ? '' : ', ' . $time . ' ' . atfa_ae_date( 'T', $ts ) );
}

/**
 * The categories members can enter (Newcomers is a tick box on member-voted entries, and Floor of the Year has no
 * entry), with what the form needs for each: the entry code, the photo or file limits and the guidance.
 */
function atfa_ae_cats() {
	static $out = null;
	if ( null !== $out ) {
		return $out;
	}
	$cfg = atfa_ae_config();
	$out = array();
	foreach ( atfa_awards_categories() as $key => $c ) {
		if ( ! in_array( $c['stream'], array( 'member', 'panel', 'excellence' ), true ) ) {
			continue;
		}
		$item = array(
			'key'    => $key,
			'name'   => $c['name'],
			'short'  => isset( $cfg['short'][ $key ] ) ? $cfg['short'][ $key ] : $c['name'],
			'full'   => $c['full'],
			'stream' => $c['stream'],
			'new'    => ! empty( $c['new'] ),
			'lead'   => isset( $c['lead'] ) ? $c['lead'] : '',
			'what'   => isset( $c['what'] ) ? $c['what'] : '',
			'not'    => isset( $c['not'] ) ? $c['not'] : '',
			'extra'  => isset( $c['extra'] ) ? array_values( (array) $c['extra'] ) : array(),
			'code'   => isset( $cfg['codes'][ $key ] ) ? $cfg['codes'][ $key ] : strtoupper( substr( preg_replace( '/[^a-z]/', '', $key ), 0, 3 ) ),
		);
		if ( 'excellence' === $c['stream'] ) {
			$item['files']    = $cfg['files'];
			$item['evidence'] = isset( $c['evidence'] ) ? $c['evidence'] : '';
			$item['nominee']  = array_merge( array( 'label' => 'Who or what are you nominating?', 'role' => 'A short description', 'role_eg' => '' ), isset( $cfg['nominee'][ $key ] ) ? (array) $cfg['nominee'][ $key ] : array() );
		} else {
			$item['photos'] = $cfg['photos'][ $c['stream'] ];
		}
		$out[ $key ] = $item;
	}
	return $out;
}

function atfa_ae_stream_label( $stream ) {
	$labels = array( 'member' => 'Member voted', 'panel' => 'Expert panel', 'excellence' => 'Excellence' );
	return isset( $labels[ $stream ] ) ? $labels[ $stream ] : '';
}

/**
 * The form's fields for a category: what each is called, whether it's required, how long it can be. The page's script
 * draws the form from this, and the same list checks what comes back.
 */
function atfa_ae_fields( $cat_key ) {
	$cats = atfa_ae_cats();
	if ( ! isset( $cats[ $cat_key ] ) ) {
		return array();
	}
	$cat    = $cats[ $cat_key ];
	$stream = $cat['stream'];
	$f      = array();
	if ( 'excellence' === $stream ) {
		$n   = $cat['nominee'];
		$f[] = array( 'key' => 'nominee', 'step' => 2, 'type' => 'text', 'label' => $n['label'], 'req' => true, 'max' => 120 );
		$f[] = array( 'key' => 'role', 'step' => 2, 'type' => 'text', 'label' => $n['role'], 'req' => false, 'max' => 160, 'ph' => $n['role_eg'] );
		$f[] = array( 'key' => 'statement', 'step' => 2, 'type' => 'textarea', 'label' => 'Nomination statement', 'req' => true, 'max' => 3000, 'rows' => 10,
			'help' => 'What they have achieved and why it deserves the award. Back it up with ' . $cat['evidence'] . ' in the next step.' );
		$f[] = array( 'key' => 'links', 'step' => 2, 'type' => 'textarea', 'label' => 'Links (optional)', 'req' => false, 'max' => 600, 'rows' => 3,
			'help' => 'Websites, videos or articles that support the nomination, one per line.' );
		$f[] = array( 'key' => 'd_accurate', 'step' => 4, 'type' => 'check', 'req' => true, 'short' => 'Declared: accurate, with permission to supply it', 'label' => 'Everything in this nomination is accurate, and we have permission to supply it and for ATFA to use it.' );
		$f[] = array( 'key' => 'd_terms', 'step' => 4, 'type' => 'check', 'req' => true, 'short' => 'Declared: accepts the T&Cs', 'label' => 'I accept the Awards Entry Terms and Conditions.', 'terms' => true );
		return $f;
	}
	$panel = 'panel' === $stream;
	$f[]   = array( 'key' => 'title', 'step' => 2, 'type' => 'text', 'label' => 'Project name', 'req' => true, 'max' => 80, 'ph' => 'e.g. Coastal house, blackbutt 130 mm',
		'help' => 'A short name members see' . ( $panel ? ' and the panel sees' : ' when voting' ) . '. No business names.' );
	$f[] = array( 'key' => 'suburb', 'step' => 2, 'type' => 'text', 'label' => 'Suburb or town', 'req' => true, 'max' => 60, 'half' => true );
	$f[] = array( 'key' => 'region', 'step' => 2, 'type' => 'text', 'label' => 'State / region', 'req' => true, 'max' => 40, 'half' => true, 'ph' => 'e.g. NSW' );
	$countries = array( 'AU' => 'Australia', 'NZ' => 'New Zealand' );
	if ( $panel ) {
		$countries['XX'] = 'Another country';
	}
	$f[] = array( 'key' => 'country', 'step' => 2, 'type' => 'select', 'label' => 'Country', 'req' => true, 'options' => $countries,
		'help' => $panel ? 'Projects outside Australia and New Zealand can be entered in this category, disclosed here.' : 'Member-voted categories are for Australian and New Zealand projects only.' );
	if ( $panel ) {
		$f[] = array( 'key' => 'country_other', 'step' => 2, 'type' => 'text', 'label' => 'Which country?', 'req' => 'if:country=XX', 'max' => 60, 'show' => 'country=XX' );
	}
	$f[] = array( 'key' => 'completed', 'step' => 2, 'type' => 'month', 'label' => 'Completed', 'req' => true, 'half' => true );
	$f[] = array( 'key' => 'area', 'step' => 2, 'type' => 'number', 'label' => 'Floor area (m²)', 'req' => false, 'max' => 7, 'half' => true, 'ph' => 'e.g. 180' );
	$f[] = array( 'key' => 'product', 'step' => 2, 'type' => 'text', 'label' => 'Product and species', 'req' => true, 'max' => 120, 'ph' => 'e.g. Blackbutt 130 x 19 mm, select grade' );
	$f[] = array( 'key' => 'method', 'step' => 2, 'type' => 'text', 'label' => 'Installation method', 'req' => true, 'max' => 160, 'ph' => 'e.g. Secret nailed to joists, sanded and finished on site' );
	$f[] = array( 'key' => 'scope', 'step' => 2, 'type' => 'text', 'label' => 'Scope of work', 'req' => true, 'max' => 200, 'ph' => 'e.g. Supply, install, sand and finish 180 m², plus the stair' );
	$extra = $cat['extra'] ? ' ' . implode( ' ', $cat['extra'] ) : '';
	$f[]   = array( 'key' => 'summary', 'step' => 2, 'type' => 'textarea', 'label' => 'Project summary', 'req' => true, 'max' => 600, 'rows' => 5,
		'help' => 'What makes this floor worth a vote' . ( $panel ? ' or a panel score' : '' ) . '.' . $extra );
	if ( $panel ) {
		$f[] = array( 'key' => 'school', 'step' => 2, 'type' => 'yesno', 'label' => 'Was it installed in a school or learning environment?', 'req' => true,
			'help' => 'Allowed in this category, disclosed here.' );
		$f[] = array( 'key' => 'technical', 'step' => 2, 'type' => 'textarea', 'label' => 'Technical statement', 'req' => true, 'max' => 2000, 'rows' => 8,
			'help' => 'What made the job difficult and how you solved it: substrate, moisture and levels, fixing, systems, finish, staging.' );
		$f[] = array( 'key' => 'systems', 'step' => 2, 'type' => 'textarea', 'label' => 'Main products, finishes and systems', 'req' => true, 'max' => 600, 'rows' => 3 );
	}
	$f[] = array( 'key' => 'contributors', 'step' => 4, 'type' => 'textarea', 'label' => 'Who else worked on it?', 'req' => 'unless:contributors_none', 'max' => 600, 'rows' => 3,
		'help' => 'Builders, architects, designers, other trades and suppliers. All contributors must be disclosed.', 'ph' => 'e.g. Builder: Smith Constructions. Architect: Studio North.' );
	$f[] = array( 'key' => 'contributors_none', 'step' => 4, 'type' => 'check', 'req' => false, 'short' => 'No other contributors', 'label' => 'No one else worked on it.' );
	if ( ! $panel ) {
		$f[] = array( 'key' => 'newcomers', 'step' => 4, 'type' => 'check', 'req' => false, 'newcomers' => true, 'short' => 'Newcomers Award',
			'label' => 'Please consider this entry for the Newcomers Award. I confirm I am in my first five years of ATFA membership and have never won an ATFA award or been a runner-up.' );
		$f[] = array( 'key' => 'd_location', 'step' => 4, 'type' => 'check', 'req' => true, 'short' => 'Declared: in Australia or New Zealand, not a school', 'label' => 'The project is in Australia or New Zealand and is not a school or learning environment.' );
	}
	$f[] = array( 'key' => 'd_period', 'step' => 4, 'type' => 'check', 'req' => true, 'short' => 'Declared: completed in the eligibility period, primarily responsible', 'label' => 'It was completed within the eligibility period and we were primarily responsible for the work.' );
	$f[] = array( 'key' => 'd_permission', 'step' => 4, 'type' => 'check', 'req' => true, 'short' => 'Declared: client permission for the photos and details', 'label' => 'The owner or client has given permission for ATFA to use the photos and project details.' );
	$f[] = array( 'key' => 'd_true', 'step' => 4, 'type' => 'check', 'req' => true, 'short' => 'Declared: true and correct, accepts the T&Cs', 'label' => 'Everything in this entry is true and correct, and I accept the Awards Entry Terms and Conditions.', 'terms' => true );
	return $f;
}

/* ---------------------------------------------------------------------------
 * The page
 * ------------------------------------------------------------------------ */

function atfa_ae_page_id() {
	$pages = get_option( 'atfa_awards_pages' );
	$id    = ( is_array( $pages ) && ! empty( $pages['enter'] ) ) ? (int) $pages['enter'] : 0;
	return ( $id && 'page' === get_post_type( $id ) ) ? $id : 0;
}

/**
 * The entry page's address, built from its path so a private page never gives out a ?page_id= link.
 */
function atfa_ae_page_url( $args = array() ) {
	global $wp_rewrite;
	$id  = atfa_ae_page_id();
	$url = home_url( '/awards/' . ATFA_AE_SLUG . '/' );
	if ( $id && $wp_rewrite && $wp_rewrite->using_permalinks() ) {
		$url = home_url( user_trailingslashit( get_page_uri( $id ), 'page' ) );
	} elseif ( $id ) {
		$url = home_url( '?page_id=' . $id );
	}
	return $args ? add_query_arg( $args, $url ) : $url;
}

function atfa_ae_is_public() {
	$id = atfa_ae_page_id();
	return $id && 'publish' === get_post_status( $id );
}

/**
 * Makes the page the first time this version runs: /awards/enter/, private, on the blank canvas template, under the
 * awards page.
 */
function atfa_ae_ensure_page() {
	if ( get_option( 'atfa_ae_page_checked' ) === ATFA_AWARDS_VERSION ) {
		return;
	}
	$pages = get_option( 'atfa_awards_pages' );
	$pages = is_array( $pages ) ? $pages : array();
	$id    = atfa_ae_page_id();
	if ( $id && 'trash' === get_post_status( $id ) ) {
		$id = 0;
	}
	if ( ! $id ) {
		$found = get_posts( array(
			'post_type'   => 'page',
			'post_status' => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'meta_key'    => '_atfa_awards_page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'  => 'enter', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'numberposts' => 1,
			'fields'      => 'ids',
		) );
		$id = $found ? (int) $found[0] : 0;
	}
	if ( ! $id ) {
		$parent = ! empty( $pages['splash'] ) && get_post( (int) $pages['splash'] ) ? (int) $pages['splash'] : 0;
		$id     = wp_insert_post( array(
			'post_type'      => 'page',
			'post_title'     => 'Enter the ATFA Flooring Awards 2027',
			'post_name'      => ATFA_AE_SLUG,
			'post_parent'    => $parent,
			'post_status'    => 'private',
			'post_content'   => '[atfa_awards_enter]',
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
			'meta_input'     => array( '_atfa_awards_page' => 'enter' ),
		), true );
		if ( is_wp_error( $id ) || ! $id ) {
			return;
		}
	}
	update_post_meta( $id, '_wp_page_template', 'atfa-awards-blank.php' );
	$pages['enter'] = (int) $id;
	update_option( 'atfa_awards_pages', $pages );
	update_option( 'atfa_ae_page_checked', ATFA_AWARDS_VERSION );
}
add_action( 'init', 'atfa_ae_ensure_page', 20 );

function atfa_ae_is_page() {
	$id = atfa_ae_page_id();
	return $id && is_page( $id );
}

/**
 * While the page is private, everyone but staff is sent to the awards page (visitors would otherwise get a "page not
 * found"). Temporary, so browsers forget it once the page is published.
 */
function atfa_ae_hidden_redirect() {
	global $wp;
	if ( is_admin() ) {
		return;
	}
	$id = atfa_ae_page_id();
	if ( ! $id || 'publish' === get_post_status( $id ) ) {
		return;
	}
	$path = trim( (string) ( isset( $wp->request ) ? $wp->request : '' ), '/' );
	$here = is_page( $id ) || ( is_404() && ( 'awards/' . ATFA_AE_SLUG === $path ) );
	if ( ! $here || atfa_awards_is_staff() ) {
		return;
	}
	$pages = get_option( 'atfa_awards_pages' );
	$to    = ( is_array( $pages ) && ! empty( $pages['splash'] ) && 'publish' === get_post_status( (int) $pages['splash'] ) ) ? get_permalink( (int) $pages['splash'] ) : home_url( '/' );
	nocache_headers();
	wp_safe_redirect( add_query_arg( 'from', 'enter', $to ), 302 );
	exit;
}
add_action( 'template_redirect', 'atfa_ae_hidden_redirect', 5 );

/**
 * The page is personal (it shows the member's own entries), so it is never cached.
 */
function atfa_ae_no_cache() {
	if ( ! atfa_ae_is_page() ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
}
add_action( 'template_redirect', 'atfa_ae_no_cache', 6 );

add_shortcode( 'atfa_awards_enter', function () {
	ob_start();
	include ATFA_AWARDS_DIR . 'views/enter.php';
	return ob_get_clean();
} );

/* ---------------------------------------------------------------------------
 * Who is entering
 * ------------------------------------------------------------------------ */

/**
 * A date from the member data ('01/06/2035', '2035-06-01' or '20350601') as Y-m-d, or ''.
 */
function atfa_ae_ymd( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value || '0' === $value ) {
		return '';
	}
	if ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $m ) ) {
		return sprintf( '%04d-%02d-%02d', $m[3], $m[2], $m[1] );
	}
	if ( preg_match( '/^(\d{4})-?(\d{2})-?(\d{2})/', $value, $m ) ) {
		return sprintf( '%04d-%02d-%02d', $m[1], $m[2], $m[3] );
	}
	return '';
}

/**
 * What the site knows about this login's membership, from the My Membership portal (the /atfa-portal/v1/me route,
 * which reads the EPOXY data on the user and the member post). Without the portal, the user's own fields are used.
 *
 * Returns null for nobody, otherwise: user_id, name, email, business, number, level, active, status, expiry and joined
 * (Y-m-d), phone, key (what entries count against: the member number, or the login when there isn't one).
 */
function atfa_ae_member( $user_id = 0 ) {
	static $cache = array();
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( ! $user_id ) {
		return null;
	}
	if ( array_key_exists( $user_id, $cache ) ) {
		return $cache[ $user_id ];
	}
	$user = get_userdata( $user_id );
	if ( ! $user ) {
		$cache[ $user_id ] = null;
		return null;
	}
	$raw = null;
	if ( get_current_user_id() === $user_id && function_exists( 'rest_do_request' ) ) {
		$server = rest_get_server();
		$routes = $server ? $server->get_routes( 'atfa-portal/v1' ) : array();
		if ( isset( $routes['/atfa-portal/v1/me'] ) ) {
			$res = rest_do_request( new WP_REST_Request( 'GET', '/atfa-portal/v1/me' ) );
			if ( $res && ! $res->is_error() && 200 === (int) $res->get_status() ) {
				$raw = $res->get_data();
			}
		}
	}
	if ( ! is_array( $raw ) ) {
		$u   = function ( $k ) use ( $user_id ) {
			return (string) get_user_meta( $user_id, $k, true );
		};
		$raw = array(
			'business_name' => $u( 'business_name' ) ? $u( 'business_name' ) : $u( 'company' ),
			'member_number' => $u( 'member_number' ),
			'member_level'  => $u( 'member_level' ),
			'expiry_date'   => $u( 'expiry_date' ),
			'join_date'     => $u( 'join_date' ),
			'status'        => $u( 'status' ),
			'mobile'        => $u( 'mobile' ),
		);
	}
	$raw = apply_filters( 'atfa_awards_member_raw', $raw, $user_id );
	$g   = function ( $k ) use ( $raw ) {
		return isset( $raw[ $k ] ) && is_scalar( $raw[ $k ] ) ? trim( (string) $raw[ $k ] ) : '';
	};
	$expiry = atfa_ae_ymd( $g( 'expiry_date' ) );
	$status = $g( 'status' );
	if ( isset( $raw['active'] ) ) {
		$active = (bool) $raw['active'];
	} else {
		$active = in_array( strtolower( $status ), array( '1', 'active' ), true ) && ( '' === $expiry || $expiry >= atfa_ae_date( 'Y-m-d', time() ) );
	}
	$name = $g( 'display_name' ) ? $g( 'display_name' ) : trim( $user->first_name . ' ' . $user->last_name );
	$m    = array(
		'user_id'  => $user_id,
		'name'     => '' !== $name ? $name : $user->display_name,
		'email'    => $user->user_email,
		'business' => $g( 'business_name' ),
		'number'   => preg_replace( '/[^A-Za-z0-9-]/', '', $g( 'member_number' ) ),
		'level'    => $g( 'member_level' ),
		'active'   => $active,
		'status'   => $status,
		'expiry'   => $expiry,
		'joined'   => atfa_ae_ymd( $g( 'join_date' ) ),
		'phone'    => $g( 'mobile' ) ? $g( 'mobile' ) : $g( 'phone' ),
	);
	$m['key'] = '' !== $m['number'] ? 'm' . $m['number'] : 'u' . $user_id;
	$m        = apply_filters( 'atfa_awards_member', $m, $user_id );
	$cache[ $user_id ] = $m;
	return $m;
}

/**
 * The person using the form: their membership, whether they may enter, and whether their entries are tests (staff).
 * Staff without a current membership on their login enter as "ATFA staff test".
 */
function atfa_ae_actor() {
	if ( ! is_user_logged_in() ) {
		return array( 'ok' => false, 'reason' => 'login', 'member' => null, 'test' => false );
	}
	$m     = atfa_ae_member();
	$staff = atfa_awards_is_staff();
	if ( $staff && ( ! $m || ! $m['active'] ) ) {
		$u = wp_get_current_user();
		$m = array(
			'user_id'  => $u->ID,
			'name'     => $u->display_name,
			'email'    => $u->user_email,
			'business' => 'ATFA staff test',
			'number'   => '',
			'level'    => 'Staff',
			'active'   => true,
			'status'   => 'Active',
			'expiry'   => '',
			'joined'   => ( (int) atfa_ae_date( 'Y', time() ) - 1 ) . '-07-01',
			'phone'    => '',
			'key'      => 's' . $u->ID,
		);
	}
	if ( $staff ) {
		return array( 'ok' => true, 'reason' => '', 'member' => $m, 'test' => true );
	}
	$lapsed = $m && $m['expiry'] && $m['expiry'] < atfa_ae_date( 'Y-m-d', time() );
	if ( $lapsed || ( $m && ! $m['active'] && '' !== $m['number'] ) ) {
		// A membership the site knows about that isn't current: renew, then enter.
		return array( 'ok' => false, 'reason' => 'lapsed', 'member' => $m, 'test' => false );
	}
	if ( ! $m || ! $m['active'] ) {
		return array( 'ok' => false, 'reason' => 'member', 'member' => $m, 'test' => false );
	}
	return array( 'ok' => true, 'reason' => '', 'member' => $m, 'test' => false );
}

/**
 * Whether the business is in its first five years at the close of entries (Newcomers Award): true, false, or null when
 * the join date isn't known.
 */
function atfa_ae_newcomer( $joined ) {
	if ( ! $joined ) {
		return null;
	}
	$close = atfa_ae_ts( atfa_ae_config()['close'] );
	$limit = atfa_ae_date( 'Y-m-d', $close ? $close : time() );
	$limit = ( (int) substr( $limit, 0, 4 ) - 5 ) . substr( $limit, 4 );
	return $joined > $limit;
}

/* ---------------------------------------------------------------------------
 * Entries
 * ------------------------------------------------------------------------ */

function atfa_ae_register_cpt() {
	register_post_type( ATFA_AE_CPT, array(
		'labels'              => array( 'name' => 'Awards entries', 'singular_name' => 'Awards entry' ),
		'description'         => 'Entries for the ATFA Flooring Awards 2027.',
		'public'              => false,
		'show_ui'             => false,
		'show_in_rest'        => false,
		'exclude_from_search' => true,
		'supports'            => array( 'title', 'author' ),
		'capability_type'     => 'post',
		'map_meta_cap'        => true,
	) );
}
add_action( 'init', 'atfa_ae_register_cpt' );

/**
 * One entry as an array, or null.
 */
function atfa_ae_get( $id ) {
	$post = get_post( (int) $id );
	if ( ! $post || ATFA_AE_CPT !== $post->post_type ) {
		return null;
	}
	$id   = (int) $post->ID;
	$meta = function ( $k, $default = '' ) use ( $id ) {
		$v = get_post_meta( $id, $k, true );
		return '' === $v || null === $v ? $default : $v;
	};
	$cat  = (string) $meta( '_ae_cat' );
	$cats = atfa_ae_cats();
	return array(
		'id'        => $id,
		'cat'       => $cat,
		'stream'    => isset( $cats[ $cat ] ) ? $cats[ $cat ]['stream'] : '',
		'code'      => (string) $meta( '_ae_code' ),
		'state'     => (string) $meta( '_ae_state', 'draft' ),
		'key'       => (string) $meta( '_ae_key' ),
		'test'      => (bool) $meta( '_ae_test', 0 ),
		'author'    => (int) $post->post_author,
		'fields'    => is_array( $meta( '_ae_fields', array() ) ) ? $meta( '_ae_fields', array() ) : array(),
		'photos'    => atfa_ae_meta_list( $id, '_ae_photos' ),
		'files'     => atfa_ae_meta_list( $id, '_ae_files' ),
		'member'    => is_array( $meta( '_ae_member', array() ) ) ? $meta( '_ae_member', array() ) : array(),
		'note'      => (string) $meta( '_ae_note' ),
		'log'       => array_values( array_filter( atfa_ae_meta_list( $id, '_ae_log' ), 'is_array' ) ),
		'created'   => strtotime( $post->post_date_gmt . ' UTC' ),
		'updated'   => (int) $meta( '_ae_updated', 0 ),
		'submitted' => (int) $meta( '_ae_submitted', 0 ),
	);
}

/**
 * The entries of a membership (its key), newest first. Withdrawn entries are included; deleted drafts are gone.
 */
function atfa_ae_entries_for( $key ) {
	if ( '' === (string) $key ) {
		return array();
	}
	$ids = get_posts( array(
		'post_type'   => ATFA_AE_CPT,
		'post_status' => 'private',
		'numberposts' => -1,
		'fields'      => 'ids',
		'orderby'     => 'date',
		'order'       => 'DESC',
		'meta_key'    => '_ae_key', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'meta_value'  => (string) $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
	) );
	$out = array();
	foreach ( $ids as $id ) {
		$e = atfa_ae_get( $id );
		if ( $e ) {
			$out[] = $e;
		}
	}
	return $out;
}

/**
 * Entries in a category that count towards the limit: submitted (or being checked by ATFA), not drafts or withdrawn.
 */
function atfa_ae_counts( $entries ) {
	$counts = array();
	foreach ( $entries as $e ) {
		if ( in_array( $e['state'], array( 'submitted', 'info', 'accepted' ), true ) ) {
			$counts[ $e['cat'] ] = isset( $counts[ $e['cat'] ] ) ? $counts[ $e['cat'] ] + 1 : 1;
		}
	}
	return $counts;
}

/**
 * A list kept in a post meta field (history, photos, files): always an array, never array( '' ).
 */
function atfa_ae_meta_list( $id, $key ) {
	$v = get_post_meta( $id, $key, true );
	return is_array( $v ) ? array_values( $v ) : array();
}

/**
 * Adds a line to the entry's history.
 */
function atfa_ae_log( $id, $what, $by = null ) {
	$log   = array_values( array_filter( atfa_ae_meta_list( $id, '_ae_log' ), 'is_array' ) );
	$user  = null === $by ? wp_get_current_user() : $by;
	$log[] = array(
		't'    => time(),
		'what' => $what,
		'by'   => $user && ! empty( $user->ID ) ? $user->display_name : 'System',
		'uid'  => $user && ! empty( $user->ID ) ? (int) $user->ID : 0,
	);
	update_post_meta( $id, '_ae_log', array_slice( $log, -200 ) );
}

/**
 * The cleaned value of each field we know for this category, from what the form sent. Unknown keys are dropped.
 */
function atfa_ae_clean( $cat, $input, $current = array() ) {
	$out = (array) $current;
	foreach ( atfa_ae_fields( $cat ) as $f ) {
		$k = $f['key'];
		if ( ! array_key_exists( $k, (array) $input ) ) {
			continue;
		}
		$v = $input[ $k ];
		switch ( $f['type'] ) {
			case 'check':
				$out[ $k ] = ! empty( $v ) && 'false' !== $v && '0' !== $v ? 1 : 0;
				break;
			case 'yesno':
				$v         = is_string( $v ) ? strtolower( $v ) : '';
				$out[ $k ] = in_array( $v, array( 'yes', 'no' ), true ) ? $v : '';
				break;
			case 'select':
				$out[ $k ] = is_string( $v ) && isset( $f['options'][ $v ] ) ? $v : '';
				break;
			case 'month':
				$out[ $k ] = is_string( $v ) && preg_match( '/^(20\d{2})-(0[1-9]|1[0-2])$/', $v ) ? $v : '';
				break;
			case 'number':
				$v         = is_scalar( $v ) ? preg_replace( '/[^0-9.]/', '', (string) $v ) : '';
				$out[ $k ] = '' !== $v ? substr( $v, 0, (int) $f['max'] ) : '';
				break;
			case 'textarea':
				$v         = is_scalar( $v ) ? sanitize_textarea_field( (string) $v ) : '';
				$out[ $k ] = function_exists( 'mb_substr' ) ? mb_substr( $v, 0, (int) $f['max'] ) : substr( $v, 0, (int) $f['max'] );
				break;
			default:
				$v         = is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
				$out[ $k ] = function_exists( 'mb_substr' ) ? mb_substr( $v, 0, (int) $f['max'] ) : substr( $v, 0, (int) $f['max'] );
		}
	}
	return $out;
}

/**
 * Whether a field must be filled in, given the other answers.
 */
function atfa_ae_required( $f, $fields ) {
	if ( true === $f['req'] ) {
		return true;
	}
	if ( is_string( $f['req'] ) && 0 === strpos( $f['req'], 'if:' ) ) {
		list( $k, $v ) = explode( '=', substr( $f['req'], 3 ) );
		return isset( $fields[ $k ] ) && (string) $fields[ $k ] === $v;
	}
	if ( is_string( $f['req'] ) && 0 === strpos( $f['req'], 'unless:' ) ) {
		$k = substr( $f['req'], 7 );
		return empty( $fields[ $k ] );
	}
	return false;
}

/**
 * What still stops an entry being submitted: a list of array( key, message ). Empty when it is ready.
 */
function atfa_ae_problems( $e ) {
	$cats = atfa_ae_cats();
	if ( ! isset( $cats[ $e['cat'] ] ) ) {
		return array( array( 'cat', 'Pick a category.' ) );
	}
	$cat  = $cats[ $e['cat'] ];
	$out  = array();
	foreach ( atfa_ae_fields( $e['cat'] ) as $f ) {
		if ( ! atfa_ae_required( $f, $e['fields'] ) ) {
			continue;
		}
		$v = isset( $e['fields'][ $f['key'] ] ) ? $e['fields'][ $f['key'] ] : '';
		if ( 'check' === $f['type'] ? empty( $v ) : '' === trim( (string) $v ) ) {
			if ( 'check' === $f['type'] ) {
				$out[] = array( $f['key'], 'Tick to confirm: ' . rtrim( $f['label'], '.' ) . '.' );
			} elseif ( 'contributors' === $f['key'] ) {
				$out[] = array( $f['key'], 'List who else worked on it, or tick "No one else worked on it".' );
			} else {
				$out[] = array( $f['key'], 'Add the ' . strtolower( rtrim( $f['label'], '?' ) ) . '.' );
			}
		}
	}
	if ( 'member' === $cat['stream'] && isset( $e['fields']['country'] ) && '' !== $e['fields']['country'] && ! in_array( $e['fields']['country'], array( 'AU', 'NZ' ), true ) ) {
		$out[] = array( 'country', 'Member-voted categories are for Australian and New Zealand projects only.' );
	}
	if ( isset( $cat['photos'] ) ) {
		$n = count( $e['photos'] );
		if ( $n < $cat['photos']['min'] ) {
			$out[] = array( 'photos', 'Add at least ' . $cat['photos']['min'] . ' photos (' . $n . ' so far).' );
		} elseif ( $n > $cat['photos']['max'] ) {
			$out[] = array( 'photos', 'Use no more than ' . $cat['photos']['max'] . ' photos.' );
		}
	}
	if ( isset( $cat['files'] ) && count( $e['files'] ) < $cat['files']['min'] ) {
		$out[] = array( 'files', 'Add at least one supporting file.' );
	}
	return $out;
}

/**
 * The entry as the page's script needs it.
 */
function atfa_ae_public( $e ) {
	$cats = atfa_ae_cats();
	$cat  = isset( $cats[ $e['cat'] ] ) ? $cats[ $e['cat'] ] : null;
	$base = atfa_ae_dir_url( $e['id'] );
	$ph   = array();
	foreach ( $e['photos'] as $p ) {
		$ph[] = array(
			'id'    => $p['id'],
			'thumb' => $base . $p['f480'],
			'large' => $base . $p['f1600'],
			'w'     => (int) $p['w'],
			'h'     => (int) $p['h'],
			'kb'    => (int) round( $p['bytes'] / 1024 ),
			'name'  => $p['name'],
		);
	}
	$fl = array();
	foreach ( $e['files'] as $f ) {
		$fl[] = array( 'id' => $f['id'], 'name' => $f['name'], 'url' => $base . $f['file'], 'kb' => (int) round( $f['bytes'] / 1024 ), 'ext' => $f['ext'] );
	}
	$name = '';
	if ( $cat && 'excellence' === $cat['stream'] ) {
		$name = isset( $e['fields']['nominee'] ) ? $e['fields']['nominee'] : '';
	} else {
		$name = isset( $e['fields']['title'] ) ? $e['fields']['title'] : '';
	}
	return array(
		'id'        => $e['id'],
		'cat'       => $e['cat'],
		'stream'    => $e['stream'],
		'code'      => $e['code'],
		'state'     => $e['state'],
		'test'      => $e['test'],
		'name'      => $name,
		'fields'    => (object) $e['fields'],
		'photos'    => $ph,
		'files'     => $fl,
		'note'      => in_array( $e['state'], array( 'info', 'rejected' ), true ) ? $e['note'] : '',
		'mine'      => get_current_user_id() === $e['author'],
		'by'        => isset( $e['member']['name'] ) ? $e['member']['name'] : '',
		'updated'   => $e['updated'] ? $e['updated'] : $e['created'],
		'submitted' => $e['submitted'],
		'problems'  => array_map( function ( $p ) {
			return array( 'key' => $p[0], 'msg' => $p[1] );
		}, atfa_ae_problems( $e ) ),
	);
}

/* ---------------------------------------------------------------------------
 * Photos and files
 * ------------------------------------------------------------------------ */

/**
 * The entry's own folder (made on first use), with a random part so its address can't be guessed.
 */
function atfa_ae_dir( $id, $make = true ) {
	$token = (string) get_post_meta( $id, '_ae_dir', true );
	if ( '' === $token ) {
		if ( ! $make ) {
			return '';
		}
		$token = (int) $id . '-' . strtolower( wp_generate_password( 12, false, false ) );
		update_post_meta( $id, '_ae_dir', $token );
	}
	$up  = wp_upload_dir();
	$dir = trailingslashit( $up['basedir'] ) . 'atfa-awards-2027/entries/' . $token . '/';
	if ( $make && ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
		$root = trailingslashit( $up['basedir'] ) . 'atfa-awards-2027/';
		foreach ( array( $root, $root . 'entries/', $dir ) as $d ) {
			if ( ! file_exists( $d . 'index.html' ) ) {
				file_put_contents( $d . 'index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
	}
	return $dir;
}

function atfa_ae_dir_url( $id ) {
	$token = (string) get_post_meta( $id, '_ae_dir', true );
	$up    = wp_upload_dir();
	return trailingslashit( $up['baseurl'] ) . 'atfa-awards-2027/entries/' . $token . '/';
}

/**
 * Saves an uploaded photo: the member's browser has already shrunk it (3000 px, JPEG), but anything bigger is shrunk
 * here too, and the copy kept never carries the camera's location data. Makes the 1600 px and 480 px copies.
 */
function atfa_ae_save_photo( $id, $file ) {
	if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) || ( ! is_uploaded_file( $file['tmp_name'] ) && ! defined( 'ATFA_AE_TESTING' ) ) ) {
		return new WP_Error( 'upload', 'The photo didn\'t arrive. Please try again.' );
	}
	$info = @getimagesize( $file['tmp_name'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( ! $info || ! in_array( $info[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP ), true ) ) {
		return new WP_Error( 'type', 'That file isn\'t a photo we can use. Please add a JPG or PNG.' );
	}
	$ed = wp_get_image_editor( $file['tmp_name'] );
	if ( is_wp_error( $ed ) ) {
		return new WP_Error( 'read', 'We couldn\'t read that photo. Please try a different one, or save it as a JPG first.' );
	}
	// Turn it the right way up if the camera only recorded the turn (browsers have usually done this already).
	if ( method_exists( $ed, 'maybe_exif_rotate' ) ) {
		$ed->maybe_exif_rotate();
	}
	$dir = atfa_ae_dir( $id );
	$n   = (int) get_post_meta( $id, '_ae_photo_n', true ) + 1;
	update_post_meta( $id, '_ae_photo_n', $n );
	$stem = 'p' . $n . '-' . strtolower( wp_generate_password( 6, false, false ) );
	$out  = array();
	foreach ( array( 'main' => 3000, 'f1600' => 1600, 'f480' => 480 ) as $k => $max ) {
		$size = $ed->get_size();
		if ( max( $size['width'], $size['height'] ) > $max ) {
			$ed->resize( $max, $max, false );
		}
		$ed->set_quality( 'f480' === $k ? 80 : 85 );
		$saved = $ed->save( $dir . $stem . ( 'main' === $k ? '' : '-' . substr( $k, 1 ) ) . '.jpg', 'image/jpeg' );
		if ( is_wp_error( $saved ) ) {
			atfa_ae_delete_files( $dir, wp_list_pluck( $out, 'file' ) );
			return new WP_Error( 'save', 'We couldn\'t save that photo. Please try again.' );
		}
		$out[ $k ] = $saved;
	}
	return array(
		'id'    => $stem,
		'file'  => $out['main']['file'],
		'f1600' => $out['f1600']['file'],
		'f480'  => $out['f480']['file'],
		'w'     => (int) $out['main']['width'],
		'h'     => (int) $out['main']['height'],
		'bytes' => (int) filesize( $dir . $out['main']['file'] ),
		'name'  => substr( sanitize_file_name( (string) $file['name'] ), 0, 80 ),
		't'     => time(),
	);
}

/**
 * Saves a supporting file for an Excellence nomination: PDF, Word, PowerPoint or an image, up to the size in the
 * settings.
 */
function atfa_ae_save_file( $id, $file ) {
	$cfg = atfa_ae_config();
	if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) || ( ! is_uploaded_file( $file['tmp_name'] ) && ! defined( 'ATFA_AE_TESTING' ) ) ) {
		return new WP_Error( 'upload', 'The file didn\'t arrive. Please try again.' );
	}
	if ( (int) $file['size'] > (int) $cfg['files']['mb'] * 1048576 ) {
		return new WP_Error( 'size', 'That file is over ' . (int) $cfg['files']['mb'] . ' MB. Please make it smaller, or split it.' );
	}
	$allowed = array(
		'pdf'  => 'application/pdf',
		'doc'  => 'application/msword',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'ppt'  => 'application/vnd.ms-powerpoint',
		'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
	);
	$check = wp_check_filetype_and_ext( $file['tmp_name'], (string) $file['name'], $allowed );
	if ( empty( $check['ext'] ) || ! isset( $allowed[ strtolower( $check['ext'] ) ] ) ) {
		return new WP_Error( 'type', 'Please add a PDF, Word or PowerPoint file, or a JPG or PNG image.' );
	}
	$ext  = strtolower( $check['ext'] );
	$dir  = atfa_ae_dir( $id );
	$n    = (int) get_post_meta( $id, '_ae_file_n', true ) + 1;
	update_post_meta( $id, '_ae_file_n', $n );
	$base = sanitize_file_name( pathinfo( (string) $file['name'], PATHINFO_FILENAME ) );
	$base = substr( '' !== $base ? $base : 'file', 0, 50 );
	$name = 'f' . $n . '-' . strtolower( wp_generate_password( 6, false, false ) ) . '-' . $base . '.' . $ext;
	$ok   = defined( 'ATFA_AE_TESTING' ) ? copy( $file['tmp_name'], $dir . $name ) : move_uploaded_file( $file['tmp_name'], $dir . $name );
	if ( ! $ok ) {
		return new WP_Error( 'save', 'We couldn\'t save that file. Please try again.' );
	}
	return array(
		'id'    => 'f' . $n,
		'file'  => $name,
		'name'  => substr( sanitize_file_name( (string) $file['name'] ), 0, 80 ),
		'ext'   => $ext,
		'bytes' => (int) filesize( $dir . $name ),
		't'     => time(),
	);
}

/**
 * Removes an entry's folder and everything in it.
 */
function atfa_ae_remove_dir( $id ) {
	$token = (string) get_post_meta( $id, '_ae_dir', true );
	if ( '' === $token || ! preg_match( '/^\d+-[a-z0-9]+$/', $token ) ) {
		return;
	}
	$up  = wp_upload_dir();
	$dir = trailingslashit( $up['basedir'] ) . 'atfa-awards-2027/entries/' . $token . '/';
	if ( ! is_dir( $dir ) ) {
		return;
	}
	foreach ( (array) glob( $dir . '*' ) as $f ) {
		if ( is_file( $f ) ) {
			wp_delete_file( $f );
		}
	}
	@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}

function atfa_ae_delete_files( $dir, $names ) {
	foreach ( $names as $n ) {
		if ( $n && false === strpos( $n, '/' ) && is_file( $dir . $n ) ) {
			wp_delete_file( $dir . $n );
		}
	}
}

/* ---------------------------------------------------------------------------
 * Checks for staff (flags)
 * ------------------------------------------------------------------------ */

/**
 * What ATFA should look at on an entry: a list of array( 'level' => 'warn' or 'info', 'text' => … ). $all is every
 * entry (for the checks across entries); pass it when flagging many at once.
 */
function atfa_ae_flags( $e, $all = null ) {
	$cfg   = atfa_ae_config();
	$cats  = atfa_ae_cats();
	$flags = array();
	$f     = $e['fields'];
	$cat   = isset( $cats[ $e['cat'] ] ) ? $cats[ $e['cat'] ] : null;
	if ( ! $cat ) {
		return array( array( 'level' => 'warn', 'text' => 'Unknown category' ) );
	}
	$m = $e['member'];
	if ( $e['test'] ) {
		$flags[] = array( 'level' => 'info', 'text' => 'Staff test entry' );
	}
	// Membership: current when entered, and still current at the close of entries.
	$close = atfa_ae_date( 'Y-m-d', atfa_ae_ts( $cfg['close'] ) );
	if ( ! $e['test'] ) {
		if ( empty( $m['active'] ) ) {
			$flags[] = array( 'level' => 'warn', 'text' => 'Membership not current when entered' );
		} elseif ( ! empty( $m['expiry'] ) && $m['expiry'] < $close ) {
			$flags[] = array( 'level' => 'warn', 'text' => 'Membership expires ' . atfa_ae_date( 'j M Y', strtotime( $m['expiry'] . ' 12:00' ) ) . ', before entries close' );
		}
	}
	$text = strtolower( implode( ' ', array_filter( array_map( 'strval', array(
		isset( $f['title'] ) ? $f['title'] : '',
		isset( $f['suburb'] ) ? $f['suburb'] : '',
		isset( $f['summary'] ) ? $f['summary'] : '',
		isset( $f['scope'] ) ? $f['scope'] : '',
		isset( $f['technical'] ) ? $f['technical'] : '',
	) ) ) ) );
	if ( 'member' === $cat['stream'] ) {
		if ( ! empty( $f['country'] ) && ! in_array( $f['country'], array( 'AU', 'NZ' ), true ) ) {
			$flags[] = array( 'level' => 'warn', 'text' => 'Project outside Australia and New Zealand in a member-voted category' );
		}
		foreach ( (array) $cfg['school_words'] as $w ) {
			if ( '' !== $w && preg_match( '/\b' . preg_quote( strtolower( $w ), '/' ) . '/', $text ) ) {
				$flags[] = array( 'level' => 'warn', 'text' => 'Possible school or learning environment ("' . $w . '") in a member-voted category' );
				break;
			}
		}
		if ( ! empty( $f['newcomers'] ) ) {
			$nc = atfa_ae_newcomer( isset( $m['joined'] ) ? $m['joined'] : '' );
			if ( false === $nc ) {
				$flags[] = array( 'level' => 'warn', 'text' => 'Newcomers ticked, but the business joined ATFA in ' . substr( $m['joined'], 0, 4 ) . ' (more than five years)' );
			} else {
				$flags[] = array( 'level' => 'info', 'text' => 'Newcomers Award opted in' . ( null === $nc ? ' (join date unknown)' : ' (joined ' . substr( $m['joined'], 0, 4 ) . ')' ) . ': check award history' );
			}
		}
	} elseif ( 'panel' === $cat['stream'] ) {
		if ( ! empty( $f['country'] ) && 'XX' === $f['country'] ) {
			$flags[] = array( 'level' => 'info', 'text' => 'Overseas project, disclosed' . ( ! empty( $f['country_other'] ) ? ' (' . $f['country_other'] . ')' : '' ) );
		}
		if ( isset( $f['school'] ) && 'yes' === $f['school'] ) {
			$flags[] = array( 'level' => 'info', 'text' => 'School or learning environment, disclosed' );
		}
	}
	// Completed within the eligibility period, once ATFA has set it.
	if ( ! empty( $f['completed'] ) && ( $cfg['period_from'] || $cfg['period_to'] ) ) {
		$done = $f['completed'];
		if ( ( $cfg['period_from'] && $done < substr( $cfg['period_from'], 0, 7 ) ) || ( $cfg['period_to'] && $done > substr( $cfg['period_to'], 0, 7 ) ) ) {
			$flags[] = array( 'level' => 'warn', 'text' => 'Completed ' . atfa_ae_month( $done ) . ', outside the eligibility period' );
		}
	}
	if ( isset( $cat['photos'] ) && in_array( $e['state'], array( 'submitted', 'info', 'accepted' ), true ) ) {
		$n = count( $e['photos'] );
		if ( $n < $cat['photos']['min'] || $n > $cat['photos']['max'] ) {
			$flags[] = array( 'level' => 'warn', 'text' => $n . ' photos (' . $cat['photos']['min'] . ' to ' . $cat['photos']['max'] . ' needed)' );
		}
	}
	// Across entries: the same business more than once (Nick, 4 Dec 2026), the limit, and look-alike projects.
	if ( null !== $all && ! $e['test'] && 'draft' !== $e['state'] && 'withdrawn' !== $e['state'] ) {
		$biz     = atfa_ae_biz_key( $m );
		$same    = array();
		$samecat = array();
		$logins  = array();
		$alike   = array();
		$title   = isset( $f['title'] ) ? atfa_ae_norm( $f['title'] ) : '';
		foreach ( $all as $o ) {
			if ( $o['id'] === $e['id'] || $o['test'] || in_array( $o['state'], array( 'draft', 'withdrawn' ), true ) ) {
				continue;
			}
			$same_biz = $o['key'] === $e['key'] || ( '' !== $biz && atfa_ae_biz_key( $o['member'] ) === $biz );
			if ( $same_biz ) {
				$same[] = $o;
				if ( $o['cat'] === $e['cat'] ) {
					$samecat[] = $o['code'];
				}
				$logins[ $o['author'] ] = true;
			}
			if ( '' !== $title && isset( $o['fields']['title'] ) && atfa_ae_norm( $o['fields']['title'] ) === $title ) {
				$alike[] = $o['code'];
			}
		}
		$logins[ $e['author'] ] = true;
		if ( count( $samecat ) + 1 > $cfg['per_category'] ) {
			$flags[] = array( 'level' => 'warn', 'text' => ( count( $samecat ) + 1 ) . ' entries from this business in this category (limit ' . $cfg['per_category'] . ')' );
		} elseif ( $samecat ) {
			$flags[] = array( 'level' => 'warn', 'text' => 'Same business, same category: ' . implode( ', ', $samecat ) . '. Check they are different projects' );
		}
		if ( count( $logins ) > 1 ) {
			$flags[] = array( 'level' => 'warn', 'text' => 'Entered by ' . count( $logins ) . ' different logins at this business' );
		}
		if ( $same && ! $samecat ) {
			$flags[] = array( 'level' => 'info', 'text' => 'This business has ' . ( count( $same ) + 1 ) . ' entries' );
		}
		if ( $alike ) {
			$flags[] = array( 'level' => 'warn', 'text' => 'Same project name as ' . implode( ', ', array_slice( $alike, 0, 3 ) ) );
		}
	}
	return $flags;
}

function atfa_ae_norm( $s ) {
	return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( (string) $s ) ) );
}

/**
 * A business for the "same business" checks: its member number when it has one, otherwise its name.
 */
function atfa_ae_biz_key( $m ) {
	if ( ! empty( $m['number'] ) ) {
		return 'm' . $m['number'];
	}
	$name = isset( $m['business'] ) ? atfa_ae_norm( preg_replace( '/\b(pty|ltd|limited|p\/l|the)\b/i', ' ', (string) $m['business'] ) ) : '';
	return '' !== $name ? 'n:' . $name : '';
}

function atfa_ae_month( $ym ) {
	if ( ! preg_match( '/^(\d{4})-(\d{2})$/', (string) $ym, $m ) ) {
		return '';
	}
	$months = array( 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' );
	return $months[ (int) $m[2] - 1 ] . ' ' . $m[1];
}

/**
 * Every entry, with its flags worked out against all the others.
 */
function atfa_ae_all() {
	static $all = null;
	if ( null !== $all ) {
		return $all;
	}
	$ids = get_posts( array( 'post_type' => ATFA_AE_CPT, 'post_status' => 'private', 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC' ) );
	$all = array();
	foreach ( $ids as $id ) {
		$e = atfa_ae_get( $id );
		if ( $e ) {
			$all[ $e['id'] ] = $e;
		}
	}
	foreach ( $all as $id => $e ) {
		$all[ $id ]['flags'] = atfa_ae_flags( $e, $all );
	}
	return $all;
}

/**
 * An entry's project name, or the nominee for an Excellence nomination.
 */
function atfa_ae_entry_name( $e ) {
	$f = $e['fields'];
	if ( 'excellence' === $e['stream'] ) {
		return isset( $f['nominee'] ) && '' !== $f['nominee'] ? $f['nominee'] : '(no name yet)';
	}
	return isset( $f['title'] ) && '' !== $f['title'] ? $f['title'] : '(no name yet)';
}

/* ---------------------------------------------------------------------------
 * Entry numbers
 * ------------------------------------------------------------------------ */

/**
 * The next free number in the category: RTG-27-014, or TEST-RTG-27-003 for a staff test.
 */
function atfa_ae_next_code( $cat, $test ) {
	$cats   = atfa_ae_cats();
	$prefix = ( $test ? 'TEST-' : '' ) . $cats[ $cat ]['code'] . '-' . atfa_ae_config()['year'] . '-';
	$seq    = get_option( 'atfa_ae_seq' );
	$seq    = is_array( $seq ) ? $seq : array();
	$k      = ( $test ? 't:' : '' ) . $cat;
	$n      = isset( $seq[ $k ] ) ? (int) $seq[ $k ] : 0;
	for ( $i = 0; $i < 50; $i++ ) {
		$n++;
		$code   = $prefix . str_pad( (string) $n, 3, '0', STR_PAD_LEFT );
		$exists = get_posts( array(
			'post_type'   => ATFA_AE_CPT,
			'post_status' => 'any',
			'numberposts' => 1,
			'fields'      => 'ids',
			'meta_key'    => '_ae_code', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'  => $code, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		) );
		if ( ! $exists ) {
			$seq[ $k ] = $n;
			update_option( 'atfa_ae_seq', $seq, false );
			return $code;
		}
	}
	return $prefix . 'X' . wp_rand( 1000, 9999 );
}

/* ---------------------------------------------------------------------------
 * REST
 * ------------------------------------------------------------------------ */

add_action( 'rest_api_init', function () {
	$ns   = 'atfa-awards/v1';
	$auth = 'atfa_ae_rest_allowed';
	register_rest_route( $ns, '/entries/me', array( 'methods' => 'GET', 'callback' => 'atfa_ae_rest_me', 'permission_callback' => $auth ) );
	register_rest_route( $ns, '/entries', array( 'methods' => 'POST', 'callback' => 'atfa_ae_rest_create', 'permission_callback' => $auth ) );
	register_rest_route( $ns, '/entries/(?P<id>\d+)', array(
		array( 'methods' => 'GET', 'callback' => 'atfa_ae_rest_get', 'permission_callback' => $auth ),
		array( 'methods' => 'POST', 'callback' => 'atfa_ae_rest_update', 'permission_callback' => $auth ),
		array( 'methods' => 'DELETE', 'callback' => 'atfa_ae_rest_delete', 'permission_callback' => $auth ),
	) );
	register_rest_route( $ns, '/entries/(?P<id>\d+)/submit', array( 'methods' => 'POST', 'callback' => 'atfa_ae_rest_submit', 'permission_callback' => $auth ) );
	register_rest_route( $ns, '/entries/(?P<id>\d+)/withdraw', array( 'methods' => 'POST', 'callback' => 'atfa_ae_rest_withdraw', 'permission_callback' => $auth ) );
	register_rest_route( $ns, '/entries/(?P<id>\d+)/photos', array( 'methods' => 'POST', 'callback' => 'atfa_ae_rest_photo_add', 'permission_callback' => $auth ) );
	register_rest_route( $ns, '/entries/(?P<id>\d+)/photos/order', array( 'methods' => 'POST', 'callback' => 'atfa_ae_rest_photo_order', 'permission_callback' => $auth ) );
	register_rest_route( $ns, '/entries/(?P<id>\d+)/photos/(?P<pid>[a-z0-9-]+)', array( 'methods' => 'DELETE', 'callback' => 'atfa_ae_rest_photo_delete', 'permission_callback' => $auth ) );
	register_rest_route( $ns, '/entries/(?P<id>\d+)/files', array( 'methods' => 'POST', 'callback' => 'atfa_ae_rest_file_add', 'permission_callback' => $auth ) );
	register_rest_route( $ns, '/entries/(?P<id>\d+)/files/(?P<fid>[a-z0-9-]+)', array( 'methods' => 'DELETE', 'callback' => 'atfa_ae_rest_file_delete', 'permission_callback' => $auth ) );
} );

function atfa_ae_rest_allowed() {
	if ( ! is_user_logged_in() ) {
		return new WP_Error( 'login', 'Please log in with your ATFA website login.', array( 'status' => 401 ) );
	}
	return true;
}

function atfa_ae_err( $msg, $status = 400, $extra = array() ) {
	return new WP_REST_Response( array_merge( array( 'ok' => false, 'message' => $msg ), $extra ), $status );
}

/**
 * Whether this person can change entries right now: members while entries are open, staff (tests) at any time.
 * Returns '' when they can, otherwise the reason.
 */
function atfa_ae_can_change( $actor, $e = null ) {
	if ( ! $actor['ok'] ) {
		return 'lapsed' === $actor['reason'] ? 'Your membership has lapsed. Please renew it on My Membership, then come back.' : 'We can\'t find a current ATFA membership on this login.';
	}
	if ( $actor['test'] ) {
		return '';
	}
	$phase = atfa_ae_phase();
	if ( 'before' === $phase ) {
		return 'Entries open ' . atfa_ae_when( 'open' ) . '.';
	}
	// After the close, an entry ATFA has asked about can still be updated.
	if ( 'closed' === $phase && ! ( $e && 'info' === $e['state'] ) ) {
		return 'Entries closed ' . atfa_ae_when( 'close' ) . '. Your entries can no longer be changed.';
	}
	return '';
}

/**
 * The entry from the request, if it belongs to this person's membership. Otherwise a REST error response.
 */
function atfa_ae_owned( $request, $actor ) {
	$e = atfa_ae_get( (int) $request['id'] );
	if ( ! $e || ! $actor['member'] || $e['key'] !== $actor['member']['key'] ) {
		return atfa_ae_err( 'That entry isn\'t one of yours.', 404 );
	}
	return $e;
}

function atfa_ae_rest_me() {
	$actor = atfa_ae_actor();
	$m     = $actor['member'];
	$list  = $m && $actor['ok'] ? atfa_ae_entries_for( $m['key'] ) : array();
	return new WP_REST_Response( array(
		'ok'      => true,
		'member'  => atfa_ae_member_public( $actor ),
		'entries' => array_map( 'atfa_ae_public', $list ),
		'counts'  => (object) atfa_ae_counts( $list ),
		'phase'   => atfa_ae_phase(),
		'locked'  => atfa_ae_can_change( $actor ),
	), 200 );
}

/**
 * The membership details the page shows ("Entering as").
 */
function atfa_ae_member_public( $actor ) {
	$m = $actor['member'];
	if ( ! $m ) {
		return null;
	}
	$nc = atfa_ae_newcomer( $m['joined'] );
	return array(
		'name'      => $m['name'],
		'email'     => $m['email'],
		'business'  => '' !== $m['business'] ? $m['business'] : $m['name'],
		'number'    => $m['number'],
		'level'     => $m['level'],
		'expiry'    => $m['expiry'] ? atfa_ae_date( 'j M Y', strtotime( $m['expiry'] . ' 12:00' ) ) : '',
		'joined'    => $m['joined'] ? substr( $m['joined'], 0, 4 ) : '',
		'newcomer'  => $nc,
		'ok'        => $actor['ok'],
		'test'      => $actor['test'],
		'initials'  => strtoupper( implode( '', array_map( function ( $w ) {
			return function_exists( 'mb_substr' ) ? mb_substr( $w, 0, 1 ) : substr( $w, 0, 1 );
		}, array_slice( preg_split( '/\s+/', trim( $m['name'] ) ), 0, 2 ) ) ) ),
	);
}

function atfa_ae_rest_get( WP_REST_Request $request ) {
	$actor = atfa_ae_actor();
	$e     = atfa_ae_owned( $request, $actor );
	if ( $e instanceof WP_REST_Response ) {
		return $e;
	}
	return new WP_REST_Response( array( 'ok' => true, 'entry' => atfa_ae_public( $e ) ), 200 );
}

/**
 * Starts a draft in a category.
 */
function atfa_ae_rest_create( WP_REST_Request $request ) {
	$actor = atfa_ae_actor();
	$why   = atfa_ae_can_change( $actor );
	if ( '' !== $why ) {
		return atfa_ae_err( $why, 403 );
	}
	$cats = atfa_ae_cats();
	$cat  = sanitize_key( (string) $request->get_param( 'cat' ) );
	if ( ! isset( $cats[ $cat ] ) ) {
		return atfa_ae_err( 'Pick a category.' );
	}
	$m = $actor['member'];
	// Fifty drafts is far more than anyone needs; this stops a runaway script.
	$drafts = 0;
	foreach ( atfa_ae_entries_for( $m['key'] ) as $o ) {
		$drafts += 'draft' === $o['state'] ? 1 : 0;
	}
	if ( $drafts >= 50 ) {
		return atfa_ae_err( 'You have a lot of drafts already. Please finish or delete some first.', 429 );
	}
	$id = wp_insert_post( array(
		'post_type'   => ATFA_AE_CPT,
		'post_status' => 'private',
		'post_title'  => ( $actor['test'] ? '[Test] ' : '' ) . $cats[ $cat ]['name'] . ' (draft)',
		'post_author' => get_current_user_id(),
		'meta_input'  => array(
			'_ae_cat'     => $cat,
			'_ae_state'   => 'draft',
			'_ae_key'     => $m['key'],
			'_ae_test'    => $actor['test'] ? 1 : 0,
			'_ae_fields'  => array(),
			'_ae_photos'  => array(),
			'_ae_files'   => array(),
			'_ae_member'  => $m,
			'_ae_updated' => time(),
		),
	), true );
	if ( is_wp_error( $id ) || ! $id ) {
		return atfa_ae_err( 'We couldn\'t start your entry. Please try again.', 500 );
	}
	atfa_ae_log( $id, 'Draft started' );
	return new WP_REST_Response( array( 'ok' => true, 'entry' => atfa_ae_public( atfa_ae_get( $id ) ) ), 200 );
}

/**
 * Saves answers as they are typed (drafts), or changes to a submitted entry. A submitted entry keeps every required
 * answer: blanking one is refused, so it stays complete.
 */
function atfa_ae_rest_update( WP_REST_Request $request ) {
	$actor = atfa_ae_actor();
	$e     = atfa_ae_owned( $request, $actor );
	if ( $e instanceof WP_REST_Response ) {
		return $e;
	}
	$why = atfa_ae_can_change( $actor, $e );
	if ( '' !== $why ) {
		return atfa_ae_err( $why, 403 );
	}
	if ( in_array( $e['state'], array( 'withdrawn', 'rejected', 'accepted' ), true ) ) {
		return atfa_ae_err( 'withdrawn' === $e['state'] ? 'This entry was withdrawn.' : 'ATFA has finished checking this entry, so it can\'t be changed. Email ' . atfa_ae_config()['reply_to'] . ' if something needs fixing.', 409 );
	}
	$cats = atfa_ae_cats();
	// The category can change while it is a draft, within the same kind of entry (the answers carry across).
	$new_cat = sanitize_key( (string) $request->get_param( 'cat' ) );
	if ( '' !== $new_cat && $new_cat !== $e['cat'] ) {
		if ( 'draft' !== $e['state'] || ! isset( $cats[ $new_cat ] ) ) {
			return atfa_ae_err( 'The category can\'t be changed after the entry is submitted. Withdraw it and enter again in the right category.', 409 );
		}
		if ( $cats[ $new_cat ]['stream'] !== $cats[ $e['cat'] ]['stream'] && ( $e['photos'] || $e['files'] ) && 'excellence' === $cats[ $new_cat ]['stream'] ) {
			return atfa_ae_err( 'Start a new entry for an Excellence nomination: it needs different details.', 409 );
		}
		update_post_meta( $e['id'], '_ae_cat', $new_cat );
		atfa_ae_log( $e['id'], 'Category changed to ' . $cats[ $new_cat ]['name'] );
		$e['cat']    = $new_cat;
		$e['stream'] = $cats[ $new_cat ]['stream'];
	}
	$input  = (array) $request->get_param( 'fields' );
	$fields = atfa_ae_clean( $e['cat'], $input, $e['fields'] );
	if ( 'draft' !== $e['state'] ) {
		foreach ( atfa_ae_fields( $e['cat'] ) as $f ) {
			if ( array_key_exists( $f['key'], $input ) && atfa_ae_required( $f, $fields ) && ( 'check' === $f['type'] ? empty( $fields[ $f['key'] ] ) : '' === trim( (string) $fields[ $f['key'] ] ) ) ) {
				return atfa_ae_err( 'This entry is submitted, so "' . rtrim( $f['label'], '.?' ) . '" can\'t be left empty.', 422, array( 'field' => $f['key'], 'value' => isset( $e['fields'][ $f['key'] ] ) ? $e['fields'][ $f['key'] ] : '' ) );
			}
		}
	}
	update_post_meta( $e['id'], '_ae_fields', $fields );
	update_post_meta( $e['id'], '_ae_updated', time() );
	$title = 'excellence' === $e['stream'] ? ( isset( $fields['nominee'] ) ? $fields['nominee'] : '' ) : ( isset( $fields['title'] ) ? $fields['title'] : '' );
	wp_update_post( array( 'ID' => $e['id'], 'post_title' => ( $e['test'] ? '[Test] ' : '' ) . ( $e['code'] ? $e['code'] . ' ' : '' ) . ( '' !== $title ? $title : $cats[ $e['cat'] ]['name'] ) ) );
	if ( 'draft' !== $e['state'] ) {
		// One history line per editing session, not one per keystroke.
		$last = end( $e['log'] );
		if ( ! $last || 'Edited after submission' !== $last['what'] || time() - (int) $last['t'] > 1800 ) {
			atfa_ae_log( $e['id'], 'Edited after submission' );
		}
	}
	return new WP_REST_Response( array( 'ok' => true, 'entry' => atfa_ae_public( atfa_ae_get( $e['id'] ) ) ), 200 );
}

/**
 * Deletes a draft (submitted entries are withdrawn instead, so ATFA keeps a record).
 */
function atfa_ae_rest_delete( WP_REST_Request $request ) {
	$actor = atfa_ae_actor();
	$e     = atfa_ae_owned( $request, $actor );
	if ( $e instanceof WP_REST_Response ) {
		return $e;
	}
	if ( 'draft' !== $e['state'] ) {
		return atfa_ae_err( 'Submitted entries are withdrawn, not deleted.', 409 );
	}
	atfa_ae_remove_dir( $e['id'] );
	wp_delete_post( $e['id'], true );
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}

function atfa_ae_rest_submit( WP_REST_Request $request ) {
	$actor = atfa_ae_actor();
	$why   = atfa_ae_can_change( $actor );
	if ( '' !== $why ) {
		return atfa_ae_err( $why, 403 );
	}
	$e = atfa_ae_owned( $request, $actor );
	if ( $e instanceof WP_REST_Response ) {
		return $e;
	}
	if ( 'draft' !== $e['state'] ) {
		return new WP_REST_Response( array( 'ok' => true, 'entry' => atfa_ae_public( $e ), 'again' => true ), 200 );
	}
	$problems = atfa_ae_problems( $e );
	if ( $problems ) {
		return atfa_ae_err( 'A few things still need doing before you can submit.', 422, array( 'problems' => array_map( function ( $p ) {
			return array( 'key' => $p[0], 'msg' => $p[1] );
		}, $problems ) ) );
	}
	$cfg    = atfa_ae_config();
	$counts = atfa_ae_counts( atfa_ae_entries_for( $e['key'] ) );
	if ( ! $e['test'] && isset( $counts[ $e['cat'] ] ) && $counts[ $e['cat'] ] >= $cfg['per_category'] ) {
		return atfa_ae_err( 'Your business already has ' . $cfg['per_category'] . ' entries in this category, the most allowed. Withdraw one to enter this project instead.', 409 );
	}
	// Refresh the membership details, so the entry keeps what was true when it was submitted.
	$m    = $actor['member'];
	$code = $e['code'] ? $e['code'] : atfa_ae_next_code( $e['cat'], $e['test'] );
	update_post_meta( $e['id'], '_ae_code', $code );
	update_post_meta( $e['id'], '_ae_state', 'submitted' );
	update_post_meta( $e['id'], '_ae_submitted', time() );
	update_post_meta( $e['id'], '_ae_updated', time() );
	update_post_meta( $e['id'], '_ae_member', $m );
	$cats  = atfa_ae_cats();
	$title = 'excellence' === $e['stream'] ? $e['fields']['nominee'] : $e['fields']['title'];
	wp_update_post( array( 'ID' => $e['id'], 'post_title' => ( $e['test'] ? '[Test] ' : '' ) . $code . ' ' . $title ) );
	atfa_ae_log( $e['id'], 'Submitted as ' . $code );
	$e = atfa_ae_get( $e['id'] );
	atfa_ae_send_submitted( $e );
	return new WP_REST_Response( array( 'ok' => true, 'entry' => atfa_ae_public( $e ), 'counts' => (object) atfa_ae_counts( atfa_ae_entries_for( $e['key'] ) ) ), 200 );
}

function atfa_ae_rest_withdraw( WP_REST_Request $request ) {
	$actor = atfa_ae_actor();
	$e     = atfa_ae_owned( $request, $actor );
	if ( $e instanceof WP_REST_Response ) {
		return $e;
	}
	$why = atfa_ae_can_change( $actor, $e );
	if ( '' !== $why ) {
		return atfa_ae_err( $why, 403 );
	}
	if ( ! in_array( $e['state'], array( 'submitted', 'info' ), true ) ) {
		return atfa_ae_err( 'Only a submitted entry can be withdrawn.', 409 );
	}
	update_post_meta( $e['id'], '_ae_state', 'withdrawn' );
	update_post_meta( $e['id'], '_ae_updated', time() );
	atfa_ae_log( $e['id'], 'Withdrawn by the entrant' );
	$e = atfa_ae_get( $e['id'] );
	atfa_ae_send_withdrawn( $e );
	return new WP_REST_Response( array( 'ok' => true, 'entry' => atfa_ae_public( $e ), 'counts' => (object) atfa_ae_counts( atfa_ae_entries_for( $e['key'] ) ) ), 200 );
}

/**
 * The entry for a photo or file change, if it can still be changed.
 */
function atfa_ae_editable( $request ) {
	$actor = atfa_ae_actor();
	$e     = atfa_ae_owned( $request, $actor );
	if ( $e instanceof WP_REST_Response ) {
		return $e;
	}
	$why = atfa_ae_can_change( $actor, $e );
	if ( '' !== $why ) {
		return atfa_ae_err( $why, 403 );
	}
	if ( ! in_array( $e['state'], array( 'draft', 'submitted', 'info' ), true ) ) {
		return atfa_ae_err( 'This entry can\'t be changed any more.', 409 );
	}
	return $e;
}

function atfa_ae_rest_photo_add( WP_REST_Request $request ) {
	$e = atfa_ae_editable( $request );
	if ( $e instanceof WP_REST_Response ) {
		return $e;
	}
	$cats = atfa_ae_cats();
	$cat  = $cats[ $e['cat'] ];
	if ( ! isset( $cat['photos'] ) ) {
		return atfa_ae_err( 'This category takes supporting files, not photos.' );
	}
	if ( count( $e['photos'] ) >= $cat['photos']['max'] ) {
		return atfa_ae_err( 'That\'s the most photos this category takes (' . $cat['photos']['max'] . '). Remove one to add another.', 409 );
	}
	$files = $request->get_file_params();
	if ( empty( $files['photo'] ) ) {
		return atfa_ae_err( 'No photo arrived. Please try again.' );
	}
	$photo = atfa_ae_save_photo( $e['id'], $files['photo'] );
	if ( is_wp_error( $photo ) ) {
		return atfa_ae_err( $photo->get_error_message(), 422 );
	}
	// Read again just before saving, so two uploads at once don't lose each other.
	$photos   = atfa_ae_meta_list( $e['id'], '_ae_photos' );
	$photos[] = $photo;
	update_post_meta( $e['id'], '_ae_photos', $photos );
	update_post_meta( $e['id'], '_ae_updated', time() );
	return new WP_REST_Response( array( 'ok' => true, 'entry' => atfa_ae_public( atfa_ae_get( $e['id'] ) ) ), 200 );
}

function atfa_ae_rest_photo_delete( WP_REST_Request $request ) {
	$e = atfa_ae_editable( $request );
	if ( $e instanceof WP_REST_Response ) {
		return $e;
	}
	$pid  = (string) $request['pid'];
	$keep = array();
	$gone = null;
	foreach ( $e['photos'] as $p ) {
		if ( $p['id'] === $pid ) {
			$gone = $p;
		} else {
			$keep[] = $p;
		}
	}
	if ( ! $gone ) {
		return new WP_REST_Response( array( 'ok' => true, 'entry' => atfa_ae_public( $e ) ), 200 );
	}
	$cats = atfa_ae_cats();
	$min  = $cats[ $e['cat'] ]['photos']['min'];
	if ( 'draft' !== $e['state'] && count( $keep ) < $min ) {
		return atfa_ae_err( 'This entry is submitted and needs at least ' . $min . ' photos. Add the new photo first, then remove this one.', 409 );
	}
	update_post_meta( $e['id'], '_ae_photos', $keep );
	update_post_meta( $e['id'], '_ae_updated', time() );
	atfa_ae_delete_files( atfa_ae_dir( $e['id'] ), array( $gone['file'], $gone['f1600'], $gone['f480'] ) );
	if ( 'draft' !== $e['state'] ) {
		atfa_ae_log( $e['id'], 'Photo removed after submission' );
	}
	return new WP_REST_Response( array( 'ok' => true, 'entry' => atfa_ae_public( atfa_ae_get( $e['id'] ) ) ), 200 );
}

/**
 * Puts the photos in the order given (the first is the cover members see when voting).
 */
function atfa_ae_rest_photo_order( WP_REST_Request $request ) {
	$e = atfa_ae_editable( $request );
	if ( $e instanceof WP_REST_Response ) {
		return $e;
	}
	$order = array_values( array_filter( array_map( 'strval', (array) $request->get_param( 'order' ) ) ) );
	$by_id = array();
	foreach ( $e['photos'] as $p ) {
		$by_id[ $p['id'] ] = $p;
	}
	$out = array();
	foreach ( $order as $pid ) {
		if ( isset( $by_id[ $pid ] ) ) {
			$out[] = $by_id[ $pid ];
			unset( $by_id[ $pid ] );
		}
	}
	foreach ( $by_id as $p ) {
		$out[] = $p;
	}
	update_post_meta( $e['id'], '_ae_photos', $out );
	update_post_meta( $e['id'], '_ae_updated', time() );
	return new WP_REST_Response( array( 'ok' => true, 'entry' => atfa_ae_public( atfa_ae_get( $e['id'] ) ) ), 200 );
}

function atfa_ae_rest_file_add( WP_REST_Request $request ) {
	$e = atfa_ae_editable( $request );
	if ( $e instanceof WP_REST_Response ) {
		return $e;
	}
	$cats = atfa_ae_cats();
	$cat  = $cats[ $e['cat'] ];
	if ( ! isset( $cat['files'] ) ) {
		return atfa_ae_err( 'This category takes photos, not files.' );
	}
	if ( count( $e['files'] ) >= $cat['files']['max'] ) {
		return atfa_ae_err( 'That\'s the most files a nomination takes (' . $cat['files']['max'] . '). Remove one to add another.', 409 );
	}
	$files = $request->get_file_params();
	if ( empty( $files['file'] ) ) {
		return atfa_ae_err( 'No file arrived. Please try again.' );
	}
	$file = atfa_ae_save_file( $e['id'], $files['file'] );
	if ( is_wp_error( $file ) ) {
		return atfa_ae_err( $file->get_error_message(), 422 );
	}
	$list   = atfa_ae_meta_list( $e['id'], '_ae_files' );
	$list[] = $file;
	update_post_meta( $e['id'], '_ae_files', $list );
	update_post_meta( $e['id'], '_ae_updated', time() );
	return new WP_REST_Response( array( 'ok' => true, 'entry' => atfa_ae_public( atfa_ae_get( $e['id'] ) ) ), 200 );
}

function atfa_ae_rest_file_delete( WP_REST_Request $request ) {
	$e = atfa_ae_editable( $request );
	if ( $e instanceof WP_REST_Response ) {
		return $e;
	}
	$fid  = (string) $request['fid'];
	$keep = array();
	$gone = null;
	foreach ( $e['files'] as $f ) {
		if ( $f['id'] === $fid ) {
			$gone = $f;
		} else {
			$keep[] = $f;
		}
	}
	if ( $gone ) {
		if ( 'draft' !== $e['state'] && ! $keep ) {
			return atfa_ae_err( 'This nomination is submitted and needs at least one supporting file. Add the new one first.', 409 );
		}
		update_post_meta( $e['id'], '_ae_files', $keep );
		update_post_meta( $e['id'], '_ae_updated', time() );
		atfa_ae_delete_files( atfa_ae_dir( $e['id'] ), array( $gone['file'] ) );
	}
	return new WP_REST_Response( array( 'ok' => true, 'entry' => atfa_ae_public( atfa_ae_get( $e['id'] ) ) ), 200 );
}

/* ---------------------------------------------------------------------------
 * Emails
 * ------------------------------------------------------------------------ */

/**
 * The entry as plain text lines, for the emails.
 */
function atfa_ae_lines( $e, $for_staff = false ) {
	$cats  = atfa_ae_cats();
	$cat   = $cats[ $e['cat'] ];
	$f     = $e['fields'];
	$lines = array( 'Category: ' . $cat['full'] . ' (' . atfa_ae_stream_label( $cat['stream'] ) . ')' );
	if ( $for_staff ) {
		$m       = $e['member'];
		$lines[] = 'Business: ' . ( ! empty( $m['business'] ) ? $m['business'] : '-' ) . ( ! empty( $m['number'] ) ? ' (member ' . $m['number'] . ')' : '' );
		$lines[] = 'Entered by: ' . ( isset( $m['name'] ) ? $m['name'] : '' ) . ' <' . ( isset( $m['email'] ) ? $m['email'] : '' ) . '>' . ( ! empty( $m['phone'] ) ? ', ' . $m['phone'] : '' );
	}
	foreach ( atfa_ae_fields( $e['cat'] ) as $fd ) {
		if ( 'check' === $fd['type'] || ! isset( $f[ $fd['key'] ] ) || '' === (string) $f[ $fd['key'] ] ) {
			continue;
		}
		$v = $f[ $fd['key'] ];
		if ( 'select' === $fd['type'] ) {
			$v = isset( $fd['options'][ $v ] ) ? $fd['options'][ $v ] : $v;
		} elseif ( 'month' === $fd['type'] ) {
			$v = atfa_ae_month( $v );
		} elseif ( 'yesno' === $fd['type'] ) {
			$v = 'yes' === $v ? 'Yes' : 'No';
		}
		$label   = rtrim( $fd['label'], '?' );
		$lines[] = $label . ': ' . ( false !== strpos( (string) $v, "\n" ) ? "\n" . $v : $v );
	}
	if ( 'excellence' !== $cat['stream'] ) {
		$lines[] = 'Photos: ' . count( $e['photos'] );
		if ( ! empty( $f['contributors_none'] ) ) {
			$lines[] = 'Contributors: none';
		}
		if ( 'member' === $cat['stream'] ) {
			$lines[] = 'Newcomers Award: ' . ( ! empty( $f['newcomers'] ) ? 'opted in' : 'no' );
		}
	} else {
		$lines[] = 'Supporting files: ' . count( $e['files'] );
	}
	return implode( "\n", $lines );
}

function atfa_ae_notify_list() {
	$list = array();
	foreach ( preg_split( '/[\s,;]+/', (string) atfa_ae_config()['notify'] ) as $a ) {
		$a = sanitize_email( $a );
		if ( $a && is_email( $a ) ) {
			$list[] = $a;
		}
	}
	return $list ? $list : array( ATFA_AWARDS_NOTIFY_TO );
}

/**
 * On submit: a confirmation to the person who entered and a notice to ATFA. A staff test goes to that person only.
 */
function atfa_ae_send_submitted( $e ) {
	$cfg   = atfa_ae_config();
	$cats  = atfa_ae_cats();
	$cat   = $cats[ $e['cat'] ];
	$m     = $e['member'];
	$test  = $e['test'];
	$me    = wp_get_current_user();
	$name  = 'excellence' === $cat['stream'] ? $e['fields']['nominee'] : $e['fields']['title'];
	$first = trim( strtok( (string) ( isset( $m['name'] ) ? $m['name'] : '' ), ' ' ) );
	$admin = admin_url( 'admin.php?page=atfa-entries&entry=' . $e['id'] );

	// To ATFA.
	$to   = $test ? array( $me->user_email ) : atfa_ae_notify_list();
	$body = ( $test ? "TEST ENTRY from a staff login. Only you got this email.\n\n" : '' )
		. 'New awards entry ' . $e['code'] . ': ' . $name . "\n\n"
		. atfa_ae_lines( $e, true ) . "\n\n"
		. 'See it in wp-admin: ' . $admin . "\n";
	wp_mail( $to, ( $test ? '[Test] ' : '' ) . 'Awards 2027 entry ' . $e['code'] . ': ' . $cat['name'] . ( ! empty( $m['business'] ) ? ', ' . $m['business'] : '' ), $body, array( 'Reply-To: ' . ( isset( $m['email'] ) ? $m['email'] : $cfg['reply_to'] ) ) );

	// To the person who entered.
	$what = 'excellence' === $cat['stream']
		? "What happens next\n- ATFA checks every nomination after entries close on " . atfa_ae_when( 'close' ) . ". We will email you if anything needs clarifying.\n- Excellence awards are judged by ATFA. One winner per category, announced at the awards dinner on Saturday 22 May 2027 at Novotel Sydney Olympic Park.\n"
		: "What happens next\n- ATFA checks eligibility after entries close on " . atfa_ae_when( 'close' ) . ". We will email you if anything needs clarifying.\n"
			. ( 'member' === $cat['stream']
				? "- Member voting runs 12 April to 2 May. Your entry appears without your business name.\n- No vote-canvassing on social media: ATFA may remove entries that are promoted for votes.\n"
				: "- The expert panel judges this category from 12 April to 2 May. There is no member voting.\n" )
			. "- Finalists are announced on 5 May. Winners at the awards dinner, Saturday 22 May 2027, Novotel Sydney Olympic Park.\n";
	$confirm = ( $test ? "TEST ENTRY. Nothing was sent to ATFA.\n\n" : '' )
		. 'Hi ' . ( '' !== $first ? $first : 'there' ) . ",\n\n"
		. 'Thanks for entering the ATFA Flooring Awards 2027. Your entry number is ' . $e['code'] . ".\n\n"
		. atfa_ae_lines( $e ) . "\n\n"
		. $what . "\n"
		. 'You can change this entry until entries close on ' . atfa_ae_when( 'close' ) . ': ' . atfa_ae_page_url() . "\n\n"
		. "Regards,\nThe ATFA team\nAU 1300 361 693 · NZ 0800 453 715\nhttps://www.atfa.com.au/";
	wp_mail( $test ? $me->user_email : ( isset( $m['email'] ) ? $m['email'] : $me->user_email ), ( $test ? '[Test] ' : '' ) . 'Your ATFA Awards 2027 entry ' . $e['code'], $confirm, array( 'Reply-To: ' . $cfg['reply_to'] ) );
}

function atfa_ae_send_withdrawn( $e ) {
	$m    = $e['member'];
	$cats = atfa_ae_cats();
	$me   = wp_get_current_user();
	$to   = $e['test'] ? array( $me->user_email ) : atfa_ae_notify_list();
	$body = 'Entry ' . $e['code'] . ' (' . $cats[ $e['cat'] ]['name'] . ') was withdrawn by ' . $me->display_name . ' <' . $me->user_email . '>' . ( ! empty( $m['business'] ) ? ', ' . $m['business'] : '' ) . ".\n\n"
		. 'See it in wp-admin: ' . admin_url( 'admin.php?page=atfa-entries&entry=' . $e['id'] ) . "\n";
	wp_mail( $to, ( $e['test'] ? '[Test] ' : '' ) . 'Awards 2027 entry withdrawn: ' . $e['code'], $body );
}
