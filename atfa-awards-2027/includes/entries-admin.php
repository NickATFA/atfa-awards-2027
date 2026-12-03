<?php
/**
 * Awards entries in wp-admin: every entry with the checks ATFA needs to make, the entry itself (photos, answers,
 * history), status changes that email the entrant, a CSV export, photo downloads and the season settings.
 *
 * Staff (atfa_awards_is_staff(): Editors, Administrators and the ATFA Staff role) can see and review entries. The
 * settings can be changed by Editors and Administrators.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function () {
	add_menu_page( 'Awards entries', 'Awards entries', atfa_awards_is_staff() ? 'read' : 'do_not_allow', 'atfa-entries', 'atfa_ae_admin_page', 'dashicons-awards', 27 );
} );

function atfa_ae_admin_states() {
	return array(
		'submitted' => 'Submitted',
		'info'      => 'Needs more information',
		'accepted'  => 'Accepted',
		'rejected'  => 'Not accepted',
		'withdrawn' => 'Withdrawn',
		'draft'     => 'Draft (not submitted)',
	);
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

function atfa_ae_admin_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=atfa-entries' ) );
}

function atfa_ae_entry_name( $e ) {
	$f = $e['fields'];
	if ( 'excellence' === $e['stream'] ) {
		return isset( $f['nominee'] ) && '' !== $f['nominee'] ? $f['nominee'] : '(no name yet)';
	}
	return isset( $f['title'] ) && '' !== $f['title'] ? $f['title'] : '(no name yet)';
}

function atfa_ae_admin_css() {
	?>
	<style>
	.ae-adm .tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:12px;margin:16px 0}
	.ae-adm .tile{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:14px 16px}
	.ae-adm .tile b{display:block;font-size:28px;line-height:1.1;margin-bottom:4px}
	.ae-adm .tile span{color:#646970;font-size:12px}
	.ae-adm .tile.warn b{color:#b32d2e}
	.ae-adm .chip{display:inline-block;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600;white-space:nowrap}
	.ae-adm .st-draft{background:#f0f0f1;color:#50575e}.ae-adm .st-submitted{background:#e7f2fe;color:#0a4b78}.ae-adm .st-info{background:#fcf0d5;color:#8a5b00}
	.ae-adm .st-accepted{background:#e5f5ea;color:#1a6b34}.ae-adm .st-rejected{background:#fbe9e7;color:#8a2424}.ae-adm .st-withdrawn{background:#f0f0f1;color:#8c8f94}
	.ae-adm .test{background:#fff3cd;color:#7a5a00}
	.ae-adm .flag{display:block;font-size:12px;line-height:1.4;margin:0 0 3px;padding-left:16px;position:relative}
	.ae-adm .flag:before{content:'';position:absolute;left:2px;top:5px;width:8px;height:8px;border-radius:50%;background:#c3c4c7}
	.ae-adm .flag.warn{color:#8a2424}.ae-adm .flag.warn:before{background:#d63638}
	.ae-adm .flag.info:before{background:#72aee6}
	.ae-adm table.widefat td,.ae-adm table.widefat th{vertical-align:top}
	.ae-adm .bycat td.n{text-align:right;width:70px}
	.ae-adm .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px}
	.ae-adm .grid figure{margin:0}.ae-adm .grid img{width:100%;aspect-ratio:1/1;object-fit:cover;border-radius:4px;display:block}
	.ae-adm .grid figcaption{font-size:11px;color:#646970;margin-top:3px}
	.ae-adm .cols{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:24px;align-items:start}
	.ae-adm .box{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:16px 18px;margin-bottom:16px}
	.ae-adm .box h2{margin:0 0 12px;font-size:15px}
	.ae-adm .kv th{width:200px;text-align:left;font-weight:600;padding:6px 10px 6px 0;color:#50575e}.ae-adm .kv td{padding:6px 0;white-space:pre-wrap}
	.ae-adm .filters{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:12px 0}
	.ae-adm .biz{font-size:11px;color:#646970;display:block}
	.ae-adm .many{display:inline-block;background:#fcf0d5;color:#8a5b00;border-radius:8px;padding:0 6px;font-size:11px;font-weight:600;margin-left:4px}
	@media (max-width:1100px){.ae-adm .cols{grid-template-columns:1fr}}
	</style>
	<?php
}

function atfa_ae_admin_page() {
	if ( ! atfa_awards_is_staff() ) {
		wp_die( 'Not allowed.' );
	}
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'entries'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$id  = isset( $_GET['entry'] ) ? (int) $_GET['entry'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	atfa_ae_admin_css();
	echo '<div class="wrap ae-adm">';
	$phase = atfa_ae_phase();
	$state = 'before' === $phase ? 'Entries open for members ' . atfa_ae_when( 'open' ) : ( 'open' === $phase ? 'Entries are open, closing ' . atfa_ae_when( 'close' ) : 'Entries closed ' . atfa_ae_when( 'close' ) );
	echo '<h1 class="wp-heading-inline">Awards entries 2027</h1> <a class="page-title-action" href="' . esc_url( atfa_ae_page_url() ) . '">Open the entry form' . ( atfa_ae_is_public() ? '' : ' (private, staff test mode)' ) . '</a>';
	echo '<p>' . esc_html( $state ) . '.</p>';
	if ( isset( $_GET['done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['done'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
	echo '<nav class="nav-tab-wrapper"><a class="nav-tab' . ( 'settings' !== $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( atfa_ae_admin_url() ) . '">Entries</a><a class="nav-tab' . ( 'settings' === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( atfa_ae_admin_url( array( 'tab' => 'settings' ) ) ) . '">Settings</a></nav>';
	if ( 'settings' === $tab ) {
		atfa_ae_admin_settings();
	} elseif ( $id ) {
		atfa_ae_admin_entry( $id );
	} else {
		atfa_ae_admin_list();
	}
	echo '</div>';
}

function atfa_ae_admin_list() {
	$all   = atfa_ae_all();
	$cats  = atfa_ae_cats();
	$g     = function ( $k, $d = '' ) {
		return isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : $d; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	};
	$f_cat   = sanitize_key( $g( 'cat' ) );
	$f_state = sanitize_key( $g( 'state' ) );
	$f_flags = '1' === $g( 'flags' );
	$f_tests = '1' === $g( 'tests' );
	$f_biz   = $g( 'biz' );
	$f_q     = strtolower( $g( 's' ) );

	// Tiles and counts: real entries only.
	$real      = array_filter( $all, function ( $e ) {
		return ! $e['test'];
	} );
	$in        = array_filter( $real, function ( $e ) {
		return in_array( $e['state'], array( 'submitted', 'info', 'accepted' ), true );
	} );
	$drafts    = count( array_filter( $real, function ( $e ) {
		return 'draft' === $e['state'];
	} ) );
	$review    = count( array_filter( $in, function ( $e ) {
		foreach ( $e['flags'] as $fl ) {
			if ( 'warn' === $fl['level'] ) {
				return true;
			}
		}
		return false;
	} ) );
	$biz       = array();
	foreach ( $in as $e ) {
		$biz[ atfa_ae_biz_key( $e['member'] ) ? atfa_ae_biz_key( $e['member'] ) : $e['key'] ] = true;
	}
	$tests     = count( $all ) - count( $real );
	echo '<div class="tiles">'
		. '<div class="tile"><b>' . count( $in ) . '</b><span>entries submitted</span></div>'
		. '<div class="tile' . ( $review ? ' warn' : '' ) . '"><b>' . (int) $review . '</b><span>need a look (red flags)</span></div>'
		. '<div class="tile"><b>' . count( $biz ) . '</b><span>businesses entered</span></div>'
		. '<div class="tile"><b>' . (int) $drafts . '</b><span>drafts not submitted yet</span></div>'
		. '<div class="tile"><b>' . (int) $tests . '</b><span>staff test entries</span></div>'
		. '</div>';

	// By category.
	$by = array();
	foreach ( $in as $e ) {
		$by[ $e['cat'] ] = isset( $by[ $e['cat'] ] ) ? $by[ $e['cat'] ] + 1 : 1;
	}
	echo '<details' . ( $f_cat || $f_state || $f_flags || $f_q || $f_biz ? '' : ' open' ) . '><summary style="cursor:pointer;font-weight:600;margin:8px 0">Entries by category</summary><table class="widefat striped bycat" style="max-width:760px"><thead><tr><th>Category</th><th class="n">Entries</th><th>Photos</th></tr></thead><tbody>';
	foreach ( array( 'member', 'panel', 'excellence' ) as $stream ) {
		echo '<tr><th colspan="3" style="background:#f6f7f7">' . esc_html( atfa_ae_stream_label( $stream ) ) . '</th></tr>';
		foreach ( $cats as $c ) {
			if ( $c['stream'] !== $stream ) {
				continue;
			}
			$n = isset( $by[ $c['key'] ] ) ? $by[ $c['key'] ] : 0;
			echo '<tr><td><a href="' . esc_url( atfa_ae_admin_url( array( 'cat' => $c['key'] ) ) ) . '">' . esc_html( $c['name'] ) . '</a></td><td class="n">' . (int) $n . '</td><td>'
				. ( $n ? '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=atfa_ae_zip&cat=' . $c['key'] ), 'atfa_ae_zip' ) ) . '">Download ' . ( 'excellence' === $stream ? 'files' : 'photos' ) . ' (ZIP)</a>' : '' ) . '</td></tr>';
		}
	}
	echo '</tbody></table></details>';

	// Filters.
	echo '<form method="get" class="filters"><input type="hidden" name="page" value="atfa-entries">';
	echo '<select name="cat"><option value="">All categories</option>';
	foreach ( $cats as $c ) {
		echo '<option value="' . esc_attr( $c['key'] ) . '"' . selected( $f_cat, $c['key'], false ) . '>' . esc_html( $c['name'] ) . '</option>';
	}
	echo '</select><select name="state"><option value="">Submitted and checking</option><option value="all"' . selected( $f_state, 'all', false ) . '>Every state</option>';
	foreach ( atfa_ae_admin_states() as $k => $label ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $f_state, $k, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
	echo '<label><input type="checkbox" name="flags" value="1"' . checked( $f_flags, true, false ) . '> Only red flags</label>';
	echo '<label><input type="checkbox" name="tests" value="1"' . checked( $f_tests, true, false ) . '> Include staff tests</label>';
	echo '<input type="search" name="s" value="' . esc_attr( $g( 's' ) ) . '" placeholder="Code, project, business, name">';
	if ( $f_biz ) {
		echo '<input type="hidden" name="biz" value="' . esc_attr( $f_biz ) . '">';
	}
	echo '<button class="button">Filter</button>';
	$export = wp_nonce_url( add_query_arg( array( 'action' => 'atfa_ae_export', 'cat' => $f_cat, 'state' => $f_state, 'tests' => $f_tests ? '1' : '' ), admin_url( 'admin-post.php' ) ), 'atfa_ae_export' );
	echo ' <a class="button" href="' . esc_url( $export ) . '">Download CSV</a>';
	if ( $f_cat || $f_state || $f_flags || $f_tests || $f_q || $f_biz ) {
		echo ' <a href="' . esc_url( atfa_ae_admin_url() ) . '">Clear</a>';
	}
	echo '</form>';

	// Entries per business, for the "same business" counts.
	$per_biz = array();
	foreach ( $in as $e ) {
		$k             = atfa_ae_biz_key( $e['member'] ) ? atfa_ae_biz_key( $e['member'] ) : $e['key'];
		$per_biz[ $k ] = isset( $per_biz[ $k ] ) ? $per_biz[ $k ] + 1 : 1;
	}
	$rows = array_filter( $all, function ( $e ) use ( $f_cat, $f_state, $f_flags, $f_tests, $f_q, $f_biz ) {
		if ( $e['test'] && ! $f_tests ) {
			return false;
		}
		if ( $f_cat && $e['cat'] !== $f_cat ) {
			return false;
		}
		if ( 'all' !== $f_state ) {
			$want = $f_state ? array( $f_state ) : array( 'submitted', 'info', 'accepted' );
			if ( ! in_array( $e['state'], $want, true ) ) {
				return false;
			}
		}
		if ( $f_flags ) {
			$warn = false;
			foreach ( $e['flags'] as $fl ) {
				$warn = $warn || 'warn' === $fl['level'];
			}
			if ( ! $warn ) {
				return false;
			}
		}
		if ( $f_biz && ( atfa_ae_biz_key( $e['member'] ) ? atfa_ae_biz_key( $e['member'] ) : $e['key'] ) !== $f_biz ) {
			return false;
		}
		if ( '' !== $f_q ) {
			$hay = strtolower( implode( ' ', array( $e['code'], atfa_ae_entry_name( $e ), isset( $e['member']['business'] ) ? $e['member']['business'] : '', isset( $e['member']['name'] ) ? $e['member']['name'] : '', isset( $e['member']['email'] ) ? $e['member']['email'] : '', isset( $e['member']['number'] ) ? $e['member']['number'] : '' ) ) );
			if ( false === strpos( $hay, $f_q ) ) {
				return false;
			}
		}
		return true;
	} );
	echo '<table class="widefat striped"><thead><tr><th style="width:120px">Entry</th><th>Project or nominee</th><th>Category</th><th>Business</th><th style="width:60px">Photos</th><th>Checks</th><th style="width:110px">State</th><th style="width:120px">Submitted</th></tr></thead><tbody>';
	if ( ! $rows ) {
		echo '<tr><td colspan="8">No entries ' . ( $all ? 'match these filters.' : 'yet. They appear here as members submit them.' ) . '</td></tr>';
	}
	$states = atfa_ae_admin_states();
	foreach ( $rows as $e ) {
		$m    = $e['member'];
		$bk   = atfa_ae_biz_key( $m ) ? atfa_ae_biz_key( $m ) : $e['key'];
		$many = isset( $per_biz[ $bk ] ) && $per_biz[ $bk ] > 1 ? '<a class="many" href="' . esc_url( atfa_ae_admin_url( array( 'biz' => $bk, 'state' => 'all' ) ) ) . '" title="Entries from this business">' . (int) $per_biz[ $bk ] . ' entries</a>' : '';
		$flags = '';
		foreach ( $e['flags'] as $fl ) {
			$flags .= '<span class="flag ' . esc_attr( $fl['level'] ) . '">' . esc_html( $fl['text'] ) . '</span>';
		}
		$count = 'excellence' === $e['stream'] ? count( $e['files'] ) . ' files' : count( $e['photos'] );
		echo '<tr><td><a href="' . esc_url( atfa_ae_admin_url( array( 'entry' => $e['id'] ) ) ) . '"><strong>' . esc_html( $e['code'] ? $e['code'] : 'Draft #' . $e['id'] ) . '</strong></a>' . ( $e['test'] ? '<br><span class="chip test">Test</span>' : '' ) . '</td>'
			. '<td><a href="' . esc_url( atfa_ae_admin_url( array( 'entry' => $e['id'] ) ) ) . '">' . esc_html( atfa_ae_entry_name( $e ) ) . '</a></td>'
			. '<td>' . esc_html( isset( $cats[ $e['cat'] ] ) ? $cats[ $e['cat'] ]['name'] : $e['cat'] ) . '</td>'
			. '<td>' . esc_html( ! empty( $m['business'] ) ? $m['business'] : '-' ) . $many . '<span class="biz">' . ( ! empty( $m['number'] ) ? 'Member ' . esc_html( $m['number'] ) . ' · ' : '' ) . esc_html( isset( $m['name'] ) ? $m['name'] : '' ) . '</span></td>'
			. '<td>' . esc_html( $count ) . '</td>'
			. '<td>' . ( $flags ? $flags : '<span style="color:#8c8f94">None</span>' ) . '</td>'
			. '<td><span class="chip st-' . esc_attr( $e['state'] ) . '">' . esc_html( isset( $states[ $e['state'] ] ) ? $states[ $e['state'] ] : $e['state'] ) . '</span></td>'
			. '<td>' . ( $e['submitted'] ? esc_html( atfa_ae_date( 'j M Y, g:i a', $e['submitted'] ) ) : '-' ) . '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p class="description">Checks run against the T&amp;Cs: membership current to the close of entries, Australia and New Zealand only and no schools in member-voted categories, the eligibility period (once it is set under Settings), photo counts, look-alike projects, and the same business entering more than once (blue is for information, red needs a look). Staff test entries are left out unless you ask for them.</p>';
}

function atfa_ae_admin_entry( $id ) {
	$all = atfa_ae_all();
	if ( ! isset( $all[ $id ] ) ) {
		echo '<p>That entry doesn\'t exist (it may have been a deleted draft). <a href="' . esc_url( atfa_ae_admin_url() ) . '">All entries</a></p>';
		return;
	}
	$e      = $all[ $id ];
	$cats   = atfa_ae_cats();
	$cat    = isset( $cats[ $e['cat'] ] ) ? $cats[ $e['cat'] ] : array( 'name' => $e['cat'], 'full' => $e['cat'], 'stream' => '' );
	$states = atfa_ae_admin_states();
	$m      = $e['member'];
	$base   = atfa_ae_dir_url( $e['id'] );
	echo '<p><a href="' . esc_url( atfa_ae_admin_url() ) . '">&larr; All entries</a></p>';
	echo '<h2 style="font-size:22px;margin:8px 0">' . esc_html( ( $e['code'] ? $e['code'] . ': ' : 'Draft: ' ) . atfa_ae_entry_name( $e ) ) . ' <span class="chip st-' . esc_attr( $e['state'] ) . '">' . esc_html( $states[ $e['state'] ] ) . '</span>' . ( $e['test'] ? ' <span class="chip test">Staff test</span>' : '' ) . '</h2>';
	echo '<p>' . esc_html( $cat['full'] . ' · ' . atfa_ae_stream_label( $cat['stream'] ) ) . '</p>';
	echo '<div class="cols"><div>';

	if ( $e['flags'] ) {
		echo '<div class="box"><h2>Checks</h2>';
		foreach ( $e['flags'] as $fl ) {
			echo '<span class="flag ' . esc_attr( $fl['level'] ) . '">' . esc_html( $fl['text'] ) . '</span>';
		}
		echo '</div>';
	}

	// Photos or files.
	if ( 'excellence' === $cat['stream'] ) {
		echo '<div class="box"><h2>Supporting files (' . count( $e['files'] ) . ')</h2>';
		if ( $e['files'] ) {
			echo '<ul>';
			foreach ( $e['files'] as $f ) {
				echo '<li><a href="' . esc_url( $base . $f['file'] ) . '" target="_blank" rel="noopener">' . esc_html( $f['name'] ) . '</a> (' . esc_html( size_format( $f['bytes'] ) ) . ')</li>';
			}
			echo '</ul><p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=atfa_ae_zip&entry=' . $e['id'] ), 'atfa_ae_zip' ) ) . '">Download all (ZIP)</a></p>';
		} else {
			echo '<p>None yet.</p>';
		}
		echo '</div>';
	} else {
		echo '<div class="box"><h2>Photos (' . count( $e['photos'] ) . ')</h2>';
		if ( $e['photos'] ) {
			echo '<div class="grid">';
			foreach ( $e['photos'] as $i => $p ) {
				echo '<figure><a href="' . esc_url( $base . $p['file'] ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $base . $p['f480'] ) . '" alt="" loading="lazy"></a><figcaption>' . ( 0 === $i ? '<strong>Cover</strong> · ' : ( $i + 1 ) . ' · ' ) . (int) $p['w'] . '×' . (int) $p['h'] . ' · ' . esc_html( size_format( $p['bytes'] ) ) . '</figcaption></figure>';
			}
			echo '</div><p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=atfa_ae_zip&entry=' . $e['id'] ), 'atfa_ae_zip' ) ) . '">Download photos (ZIP)</a></p>';
		} else {
			echo '<p>None yet.</p>';
		}
		echo '</div>';
	}

	// Answers.
	echo '<div class="box"><h2>The entry</h2><table class="kv">';
	foreach ( atfa_ae_fields( $e['cat'] ) as $fd ) {
		$v = isset( $e['fields'][ $fd['key'] ] ) ? $e['fields'][ $fd['key'] ] : '';
		if ( 'check' === $fd['type'] ) {
			$v = $v ? 'Yes' : 'No';
		} elseif ( 'select' === $fd['type'] ) {
			$v = isset( $fd['options'][ $v ] ) ? $fd['options'][ $v ] : $v;
		} elseif ( 'month' === $fd['type'] ) {
			$v = atfa_ae_month( $v );
		} elseif ( 'yesno' === $fd['type'] ) {
			$v = 'yes' === $v ? 'Yes' : ( 'no' === $v ? 'No' : '' );
		}
		$label = isset( $fd['short'] ) ? $fd['short'] : $fd['label'];
		echo '<tr><th>' . esc_html( $label ) . '</th><td>' . ( '' === (string) $v ? '<span style="color:#8c8f94">-</span>' : esc_html( $v ) ) . '</td></tr>';
	}
	echo '</table></div>';

	// History.
	echo '<div class="box"><h2>History</h2><table class="kv">';
	foreach ( array_reverse( $e['log'] ) as $l ) {
		echo '<tr><th>' . esc_html( atfa_ae_date( 'j M Y, g:i a', $l['t'] ) ) . '</th><td>' . esc_html( $l['what'] . ' · ' . $l['by'] ) . '</td></tr>';
	}
	echo '</table></div>';
	echo '</div><div>';

	// Status, with an email to the entrant.
	echo '<div class="box"><h2>Status</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'atfa_ae_state_' . $e['id'] );
	echo '<input type="hidden" name="action" value="atfa_ae_state"><input type="hidden" name="entry" value="' . (int) $e['id'] . '">';
	echo '<p><select name="state" style="width:100%">';
	foreach ( $states as $k => $label ) {
		if ( 'draft' === $k && 'draft' !== $e['state'] ) {
			continue;
		}
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $e['state'], $k, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></p><p><label for="ae-note"><strong>Message to the entrant</strong> (shown on their entry and emailed)</label><textarea id="ae-note" name="note" rows="4" style="width:100%" placeholder="e.g. Please add a photo without the logo on the van in photo 3.">' . esc_textarea( $e['note'] ) . '</textarea></p>';
	echo '<p><label><input type="checkbox" name="email" value="1" checked> Email the entrant about this change</label></p>';
	echo '<p><button class="button button-primary">Save status</button></p></form>';
	echo '<p class="description">Needs more information keeps the entry open for the entrant to change, even after entries close. Not accepted and Accepted lock it.</p></div>';

	// Entrant.
	echo '<div class="box"><h2>Entrant</h2><table class="kv">';
	$rows = array(
		'Business'   => isset( $m['business'] ) ? $m['business'] : '',
		'Membership' => isset( $m['number'] ) && $m['number'] ? $m['number'] . ( ! empty( $m['level'] ) ? ' · ' . $m['level'] : '' ) : ( ! empty( $m['level'] ) ? $m['level'] : '' ),
		'Financial'  => ! empty( $m['active'] ) ? 'Yes' . ( ! empty( $m['expiry'] ) ? ', to ' . atfa_ae_date( 'j M Y', strtotime( $m['expiry'] . ' 12:00' ) ) : '' ) : 'No',
		'Joined'     => ! empty( $m['joined'] ) ? atfa_ae_date( 'j M Y', strtotime( $m['joined'] . ' 12:00' ) ) : '',
		'Entered by' => isset( $m['name'] ) ? $m['name'] : '',
		'Email'      => isset( $m['email'] ) ? $m['email'] : '',
		'Phone'      => isset( $m['phone'] ) ? $m['phone'] : '',
	);
	foreach ( $rows as $k => $v ) {
		if ( 'Email' === $k && $v ) {
			echo '<tr><th>' . esc_html( $k ) . '</th><td><a href="mailto:' . esc_attr( $v ) . '?subject=' . rawurlencode( 'Your ATFA Awards 2027 entry ' . $e['code'] ) . '">' . esc_html( $v ) . '</a></td></tr>';
			continue;
		}
		echo '<tr><th>' . esc_html( $k ) . '</th><td>' . esc_html( '' !== (string) $v ? $v : '-' ) . '</td></tr>';
	}
	echo '</table>';
	$bk     = atfa_ae_biz_key( $m ) ? atfa_ae_biz_key( $m ) : $e['key'];
	$others = array_filter( $all, function ( $o ) use ( $e, $bk ) {
		return $o['id'] !== $e['id'] && ( $o['key'] === $e['key'] || ( atfa_ae_biz_key( $o['member'] ) ? atfa_ae_biz_key( $o['member'] ) : $o['key'] ) === $bk );
	} );
	if ( $others ) {
		echo '<p><strong>Other entries from this business</strong></p><ul>';
		foreach ( $others as $o ) {
			echo '<li><a href="' . esc_url( atfa_ae_admin_url( array( 'entry' => $o['id'] ) ) ) . '">' . esc_html( ( $o['code'] ? $o['code'] : 'Draft' ) . ': ' . atfa_ae_entry_name( $o ) ) . '</a> · ' . esc_html( $states[ $o['state'] ] . ( isset( $o['member']['name'] ) ? ', by ' . $o['member']['name'] : '' ) ) . '</li>';
		}
		echo '</ul>';
	}
	echo '</div>';

	if ( $e['test'] || 'draft' === $e['state'] ) {
		echo '<div class="box"><h2>Delete</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'atfa_ae_delete_' . $e['id'] );
		echo '<input type="hidden" name="action" value="atfa_ae_delete"><input type="hidden" name="entry" value="' . (int) $e['id'] . '">';
		echo '<p>' . ( $e['test'] ? 'This is a staff test entry.' : 'This draft was never submitted.' ) . ' Deleting it removes its photos and files too, and can\'t be undone.</p>';
		echo '<p><label><input type="checkbox" name="sure" value="1" required> Yes, delete it</label></p><p><button class="button button-link-delete">Delete for good</button></p></form></div>';
	}
	echo '</div></div>';
}

function atfa_ae_admin_settings() {
	$cfg = atfa_ae_config();
	$can = current_user_can( 'edit_pages' );
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="max-width:760px">';
	wp_nonce_field( 'atfa_ae_settings' );
	echo '<input type="hidden" name="action" value="atfa_ae_settings"><table class="form-table" role="presentation">';
	$row = function ( $key, $label, $help, $type = 'text' ) use ( $cfg, $can ) {
		echo '<tr><th scope="row"><label for="ae-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input type="' . esc_attr( $type ) . '" class="regular-text" id="ae-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $cfg[ $key ] ) . '"' . ( $can ? '' : ' disabled' ) . '><p class="description">' . esc_html( $help ) . '</p></td></tr>';
	};
	$row( 'open', 'Entries open', 'Sydney time, as 2027-02-01 00:00. Members can enter from then (once the entry page is published). Staff can make test entries any time.' );
	$row( 'close', 'Entries close', 'Sydney time, as 2027-03-31 23:59. After this members can see their entries but not change them.' );
	$row( 'period_from', 'Eligibility period from', 'Projects completed from this date (2025-01-01). Leave blank until ATFA confirms it. An entry outside the period is flagged, not blocked.' );
	$row( 'period_to', 'Eligibility period to', 'Projects completed up to this date (2027-03-31).' );
	$row( 'notify', 'Email every entry to', 'Comma separated. Each submitted or withdrawn entry is emailed here.' );
	$row( 'terms_url', 'Terms and conditions page', 'The awards entry T&Cs the declarations link to.', 'url' );
	echo '</table>';
	if ( $can ) {
		submit_button( 'Save settings' );
	} else {
		echo '<p>Only Editors and Administrators can change these.</p>';
	}
	echo '</form>';
	echo '<p class="description">Three entries per business per category, the photo counts (member voted 5 to 10, expert panel 8 to 15) and the supporting files (1 to 10, up to ' . (int) $cfg['files']['mb'] . ' MB each) are set in data/entries.php in the plugin.</p>';
}

/* ---------------------------------------------------------------------------
 * Actions
 * ------------------------------------------------------------------------ */

add_action( 'admin_post_atfa_ae_settings', function () {
	if ( ! current_user_can( 'edit_pages' ) || ! check_admin_referer( 'atfa_ae_settings' ) ) {
		wp_die( 'Not allowed.' );
	}
	$out = array();
	foreach ( array( 'open', 'close', 'period_from', 'period_to' ) as $k ) {
		$v = isset( $_POST[ $k ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ) : '';
		if ( '' !== $v && ! preg_match( '/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2})?$/', $v ) ) {
			wp_safe_redirect( atfa_ae_admin_url( array( 'tab' => 'settings', 'done' => 'Dates need to look like 2027-03-31 or 2027-03-31 23:59. Nothing was saved.' ) ) );
			exit;
		}
		$out[ $k ] = $v;
	}
	$out['notify']    = isset( $_POST['notify'] ) ? sanitize_text_field( wp_unslash( $_POST['notify'] ) ) : '';
	$out['terms_url'] = isset( $_POST['terms_url'] ) ? esc_url_raw( wp_unslash( $_POST['terms_url'] ) ) : '';
	update_option( 'atfa_ae_settings', $out );
	wp_safe_redirect( atfa_ae_admin_url( array( 'tab' => 'settings', 'done' => 'Settings saved.' ) ) );
	exit;
} );

add_action( 'admin_post_atfa_ae_state', function () {
	$id = isset( $_POST['entry'] ) ? (int) $_POST['entry'] : 0;
	if ( ! atfa_awards_is_staff() || ! check_admin_referer( 'atfa_ae_state_' . $id ) ) {
		wp_die( 'Not allowed.' );
	}
	$e     = atfa_ae_get( $id );
	$state = isset( $_POST['state'] ) ? sanitize_key( wp_unslash( $_POST['state'] ) ) : '';
	$note  = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
	$states = atfa_ae_admin_states();
	if ( ! $e || ! isset( $states[ $state ] ) || ( 'draft' === $state && 'draft' !== $e['state'] ) ) {
		wp_die( 'That entry or status isn\'t right.' );
	}
	if ( 'draft' === $e['state'] && 'draft' !== $state && ! $e['code'] ) {
		update_post_meta( $id, '_ae_code', atfa_ae_next_code( $e['cat'], $e['test'] ) );
		update_post_meta( $id, '_ae_submitted', time() );
	}
	$changed = $state !== $e['state'];
	update_post_meta( $id, '_ae_state', $state );
	update_post_meta( $id, '_ae_note', $note );
	atfa_ae_log( $id, ( $changed ? 'Status set to ' . $states[ $state ] : 'Message updated' ) . ( '' !== $note ? ': ' . $note : '' ) );
	$sent = '';
	if ( ! empty( $_POST['email'] ) ) {
		$e = atfa_ae_get( $id );
		$m = $e['member'];
		$to = $e['test'] ? wp_get_current_user()->user_email : ( isset( $m['email'] ) ? $m['email'] : '' );
		if ( $to ) {
			$first = trim( strtok( (string) ( isset( $m['name'] ) ? $m['name'] : '' ), ' ' ) );
			$cats  = atfa_ae_cats();
			$lead  = array(
				'submitted' => 'Your entry is back with ATFA for checking.',
				'info'      => 'ATFA needs a little more information about your entry before it goes to judging.',
				'accepted'  => 'Good news: your entry has been checked and accepted. It goes to ' . ( 'member' === $e['stream'] ? 'member voting from 12 April' : 'judging' ) . '.',
				'rejected'  => 'Your entry has been checked and unfortunately can\'t go ahead in the 2027 awards.',
				'withdrawn' => 'Your entry has been withdrawn.',
			);
			$body = ( $e['test'] ? "TEST ENTRY. Only you got this email.\n\n" : '' )
				. 'Hi ' . ( '' !== $first ? $first : 'there' ) . ",\n\n"
				. $lead[ $state ] . "\n\n"
				. 'Entry ' . $e['code'] . ': ' . atfa_ae_entry_name( $e ) . ' (' . $cats[ $e['cat'] ]['name'] . ")\n\n"
				. ( '' !== $note ? $note . "\n\n" : '' )
				. ( 'info' === $state ? 'You can update your entry here: ' . atfa_ae_page_url() . "\n\n" : '' )
				. "Regards,\nThe ATFA team\nAU 1300 361 693 · NZ 0800 453 715\nhttps://www.atfa.com.au/";
			$subjects = array(
				'submitted' => 'Your ATFA Awards 2027 entry ' . $e['code'],
				'info'      => 'More information needed: ATFA Awards 2027 entry ' . $e['code'],
				'accepted'  => 'Accepted: ATFA Awards 2027 entry ' . $e['code'],
				'rejected'  => 'Your ATFA Awards 2027 entry ' . $e['code'],
				'withdrawn' => 'Withdrawn: ATFA Awards 2027 entry ' . $e['code'],
			);
			wp_mail( $to, ( $e['test'] ? '[Test] ' : '' ) . $subjects[ $state ], $body, array( 'Reply-To: ' . atfa_ae_config()['reply_to'] ) );
			atfa_ae_log( $id, 'Emailed ' . $to );
			$sent = ' and emailed ' . $to;
		}
	}
	wp_safe_redirect( atfa_ae_admin_url( array( 'entry' => $id, 'done' => 'Saved' . $sent . '.' ) ) );
	exit;
} );

add_action( 'admin_post_atfa_ae_delete', function () {
	$id = isset( $_POST['entry'] ) ? (int) $_POST['entry'] : 0;
	if ( ! atfa_awards_is_staff() || ! check_admin_referer( 'atfa_ae_delete_' . $id ) || empty( $_POST['sure'] ) ) {
		wp_die( 'Not allowed.' );
	}
	$e = atfa_ae_get( $id );
	if ( ! $e || ! ( $e['test'] || 'draft' === $e['state'] ) ) {
		wp_die( 'Only staff test entries and drafts can be deleted. Set a real entry to Withdrawn or Not accepted instead.' );
	}
	atfa_ae_remove_dir( $id );
	wp_delete_post( $id, true );
	wp_safe_redirect( atfa_ae_admin_url( array( 'done' => 'Entry deleted.' ) ) );
	exit;
} );

/**
 * CSV of entries: one row each, every answer, the membership details and the photo links.
 */
add_action( 'admin_post_atfa_ae_export', function () {
	if ( ! atfa_awards_is_staff() || ! check_admin_referer( 'atfa_ae_export' ) ) {
		wp_die( 'Not allowed.' );
	}
	$cat   = isset( $_GET['cat'] ) ? sanitize_key( wp_unslash( $_GET['cat'] ) ) : '';
	$state = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : '';
	$tests = ! empty( $_GET['tests'] );
	$cats  = atfa_ae_cats();
	$keys  = array();
	$label = array();
	foreach ( $cats as $c ) {
		foreach ( atfa_ae_fields( $c['key'] ) as $fd ) {
			if ( ! isset( $label[ $fd['key'] ] ) ) {
				$keys[]               = $fd['key'];
				$label[ $fd['key'] ] = isset( $fd['short'] ) ? $fd['short'] : rtrim( $fd['label'], '?' );
			}
		}
	}
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="awards-2027-entries-' . atfa_ae_date( 'Y-m-d', time() ) . '.csv"' );
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	$head = array( 'Entry', 'State', 'Test', 'Category', 'Stream', 'Business', 'Member number', 'Level', 'Financial to', 'Joined', 'Entered by', 'Email', 'Phone', 'Submitted', 'Updated' );
	foreach ( $keys as $k ) {
		$head[] = $label[ $k ];
	}
	$head = array_merge( $head, array( 'Photos', 'Photo links', 'Files', 'Checks' ) );
	fputcsv( $out, $head );
	$states = atfa_ae_admin_states();
	foreach ( atfa_ae_all() as $e ) {
		if ( ( $e['test'] && ! $tests ) || ( $cat && $e['cat'] !== $cat ) ) {
			continue;
		}
		if ( 'all' !== $state && ! in_array( $e['state'], $state ? array( $state ) : array( 'submitted', 'info', 'accepted' ), true ) ) {
			continue;
		}
		$m    = $e['member'];
		$base = atfa_ae_dir_url( $e['id'] );
		$row  = array(
			$e['code'], $states[ $e['state'] ], $e['test'] ? 'Yes' : '', isset( $cats[ $e['cat'] ] ) ? $cats[ $e['cat'] ]['name'] : $e['cat'], atfa_ae_stream_label( $e['stream'] ),
			isset( $m['business'] ) ? $m['business'] : '', isset( $m['number'] ) ? $m['number'] : '', isset( $m['level'] ) ? $m['level'] : '', isset( $m['expiry'] ) ? $m['expiry'] : '', isset( $m['joined'] ) ? $m['joined'] : '',
			isset( $m['name'] ) ? $m['name'] : '', isset( $m['email'] ) ? $m['email'] : '', isset( $m['phone'] ) ? $m['phone'] : '',
			$e['submitted'] ? atfa_ae_date( 'Y-m-d H:i', $e['submitted'] ) : '', $e['updated'] ? atfa_ae_date( 'Y-m-d H:i', $e['updated'] ) : '',
		);
		foreach ( $keys as $k ) {
			$v = isset( $e['fields'][ $k ] ) ? $e['fields'][ $k ] : '';
			if ( 'country' === $k ) {
				$v = array( 'AU' => 'Australia', 'NZ' => 'New Zealand', 'XX' => 'Another country' )[ $v ] ?? $v;
			} elseif ( 'completed' === $k ) {
				$v = atfa_ae_month( $v );
			} elseif ( 0 === strpos( $k, 'd_' ) || 'newcomers' === $k || 'contributors_none' === $k ) {
				$v = isset( $e['fields'][ $k ] ) ? ( $v ? 'Yes' : 'No' ) : '';
			}
			// A leading = + - or @ would be read as a formula by Excel.
			$v     = (string) $v;
			$row[] = preg_match( '/^[=+\-@]/', $v ) ? "'" . $v : $v;
		}
		$row[] = count( $e['photos'] );
		$row[] = implode( ' ', array_map( function ( $p ) use ( $base ) {
			return $base . $p['file'];
		}, $e['photos'] ) );
		$row[] = implode( ' ', array_map( function ( $f ) use ( $base ) {
			return $base . $f['file'];
		}, $e['files'] ) );
		$row[] = implode( '; ', wp_list_pluck( $e['flags'], 'text' ) );
		fputcsv( $out, $row );
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	exit;
} );

/**
 * A ZIP of the full-size photos (or supporting files) of one entry, or of every submitted entry in a category, one
 * folder per entry.
 */
add_action( 'admin_post_atfa_ae_zip', function () {
	if ( ! atfa_awards_is_staff() || ! check_admin_referer( 'atfa_ae_zip' ) ) {
		wp_die( 'Not allowed.' );
	}
	if ( ! class_exists( 'ZipArchive' ) ) {
		wp_die( 'This server can\'t make ZIP files. Open the photos from the entry instead.' );
	}
	$id   = isset( $_GET['entry'] ) ? (int) $_GET['entry'] : 0;
	$cat  = isset( $_GET['cat'] ) ? sanitize_key( wp_unslash( $_GET['cat'] ) ) : '';
	$list = array();
	if ( $id ) {
		$e = atfa_ae_get( $id );
		if ( $e ) {
			$list[] = $e;
		}
		$name = $e && $e['code'] ? $e['code'] : 'entry-' . $id;
	} else {
		foreach ( atfa_ae_all() as $e ) {
			if ( $e['cat'] === $cat && ! $e['test'] && in_array( $e['state'], array( 'submitted', 'info', 'accepted' ), true ) ) {
				$list[] = $e;
			}
		}
		$cats = atfa_ae_cats();
		$name = 'awards-2027-' . ( isset( $cats[ $cat ] ) ? $cats[ $cat ]['code'] : 'entries' );
	}
	if ( ! $list ) {
		wp_die( 'Nothing to download.' );
	}
	@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	$tmp = wp_tempnam( $name . '.zip' );
	$zip = new ZipArchive();
	if ( true !== $zip->open( $tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
		wp_die( 'Couldn\'t make the ZIP.' );
	}
	foreach ( $list as $e ) {
		$dir    = atfa_ae_dir( $e['id'], false );
		$folder = count( $list ) > 1 ? ( $e['code'] ? $e['code'] : 'draft-' . $e['id'] ) . '/' : '';
		if ( ! $dir ) {
			continue;
		}
		foreach ( $e['photos'] as $i => $p ) {
			if ( is_file( $dir . $p['file'] ) ) {
				$zip->addFile( $dir . $p['file'], $folder . ( $e['code'] ? $e['code'] : 'draft' ) . '-' . str_pad( (string) ( $i + 1 ), 2, '0', STR_PAD_LEFT ) . ( 0 === $i ? '-cover' : '' ) . '.jpg' );
			}
		}
		foreach ( $e['files'] as $i => $f ) {
			if ( is_file( $dir . $f['file'] ) ) {
				$zip->addFile( $dir . $f['file'], $folder . ( $i + 1 ) . '-' . $f['name'] );
			}
		}
	}
	$zip->close();
	nocache_headers();
	header( 'Content-Type: application/zip' );
	header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name ) . '.zip"' );
	header( 'Content-Length: ' . filesize( $tmp ) );
	readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
	wp_delete_file( $tmp );
	exit;
} );
