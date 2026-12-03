<?php
/**
 * The weekend dashboard at /weekend-dashboard/, rendered by [atfa_weekend_dashboard] for staff only. The figures come
 * from includes/dashboard.php. The look follows the Monday Brief: a dark banner, a row of figures, a heads-up, then tabs.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$st    = atfa_wd_stands();
$aw    = atfa_wd_awards();
$sp    = atfa_wd_sponsors();
$bk    = atfa_wd_breakfast();
$dates = atfa_wd_dates();
$heads = atfa_wd_heads_up( $st, $aw, $sp, $bk );
$tz    = new DateTimeZone( 'Australia/Sydney' );
$fmt   = function ( $format, $ts ) use ( $tz ) {
	$d = new DateTime( '@' . (int) $ts );
	$d->setTimezone( $tz );
	return $d->format( $format );
};
$plural = function ( $n, $one, $many = null ) {
	return (int) $n . ' ' . ( 1 === (int) $n ? $one : ( null === $many ? $one . 's' : $many ) );
};
$pct = function ( $n, $of ) {
	return $of > 0 ? max( 0, min( 100, round( 100 * $n / $of, 2 ) ) ) : 0;
};
$streams = array( 'member' => 'Member voted', 'panel' => 'Expert panel', 'excellence' => 'Excellence', 'newcomers' => 'Newcomers', 'major' => 'Major award' );
$stream  = function ( $s ) use ( $streams ) {
	return isset( $streams[ $s ] ) ? $streams[ $s ] : ucfirst( (string) $s );
};

$now     = time();
$expo_d  = atfa_wd_days( '2027-05-21' );
$xs      = function_exists( 'atfa_expo27_settings' ) ? atfa_expo27_settings() : array();
$offer   = function_exists( 'atfa_aws_offer' ) ? atfa_aws_offer() : array();
$per     = isset( $offer['dinner']['tickets'] ) ? (int) $offer['dinner']['tickets'] : 2;
$bkinfo  = function_exists( 'atfa_bk_info' ) ? atfa_bk_info() : array();
$wk      = function_exists( 'atfa_wk_info' ) ? atfa_wk_info() : array();
$tickets = isset( $wk['dinner_tickets'] ) ? (string) $wk['dinner_tickets'] : '';
$aws_ok  = function_exists( 'atfa_aws_settings' ) && current_user_can( 'public' === atfa_aws_settings()['access'] ? 'edit_pages' : 'manage_options' );

// Where the stand figures came from.
$st_ts = $st['updated'] ? strtotime( $st['updated'] ) : 0;
if ( 'live' === $st['source'] && $st_ts ) {
	$sheet_line = 'stands read from the sheet at ' . $fmt( 'g:i a', $st_ts );
} elseif ( 'stale' === $st['source'] && $st_ts ) {
	$sheet_line = 'the stand sheet didn\'t answer, so stands are as at ' . $fmt( 'j M, g:i a', $st_ts );
} else {
	$sheet_line = 'the stand sheet can\'t be read right now';
}

// The buttons in the banner: only the screens this login can open.
$links   = array();
$links[] = array( 'label' => 'Refresh', 'url' => add_query_arg( 'refresh', wp_create_nonce( 'atfa_wd_refresh' ), atfa_wd_page_url() ), 'primary' => true );
if ( ! empty( $st['sheet'] ) ) {
	$links[] = array( 'label' => 'Stand sheet', 'url' => $st['sheet'], 'new' => true );
}
$links[] = array( 'label' => 'Floor plan', 'url' => home_url( '/' . ( ! empty( $xs['page_slug'] ) ? $xs['page_slug'] : 'expo-2027' ) . '/' ) );
if ( ! empty( $aw['ok'] ) ) {
	$links[] = array( 'label' => 'Awards entries', 'url' => $aw['admin'] );
}
if ( ! empty( $sp['ok'] ) && $aws_ok ) {
	$links[] = array( 'label' => 'Sponsorship', 'url' => $sp['admin'] );
}
if ( ! empty( $bk['ok'] ) && current_user_can( 'edit_posts' ) ) {
	$links[] = array( 'label' => 'Breakfast RSVPs', 'url' => $bk['admin'] );
}

$tabs = array(
	'stands'    => array( 'Expo stands', ( $st['counts']['sold'] ) . '/' . $st['total'] ),
	'entries'   => array( 'Awards entries', ! empty( $aw['ok'] ) ? $aw['entries'] : 0 ),
	'sponsors'  => array( 'Category sponsors', ! empty( $sp['ok'] ) ? $sp['counts']['taken'] . '/' . $sp['total'] : 0 ),
	'breakfast' => array( 'Ladies Breakfast', ! empty( $bk['ok'] ) ? $bk['seats'] . '/' . $bk['places'] : 0 ),
	'dates'     => array( 'Key dates', count( $dates ) ),
	'connect'   => array( 'Not connected yet', 4 ),
);
$first = 'stands';
?>
<style>
body.atfa-awards-canvas{margin:0;background:#F3F2EE}
.wd{--bg:#F3F2EE;--surface:#FFFFFF;--surface-2:#F8F7F4;--ink:#1A1A1A;--ink-2:#45443F;--muted:#767470;--line:#E3E1DB;--line-2:#CFCCC4;--accent:#EB9719;--accent-ink:#1A1A1A;--accent-soft:#FBEBD2;--banner:#1A1A1A;--banner-ink:#FFFFFF;--banner-muted:#A3A19B;--banner-line:#2E2E2E;--good:#1E7A46;--good-soft:#E1F1E7;--warn:#8F5F00;--warn-soft:#FAEFD0;--crit:#B3261E;--crit-soft:#FBE3E0;--admin:#2C5DA8;--admin-soft:#E1EAF8;--neutral:#5E646C;--neutral-soft:#EAECEE;--display:'Montserrat',system-ui,-apple-system,'Segoe UI',sans-serif;--body:'Public Sans',system-ui,-apple-system,'Segoe UI',sans-serif;max-width:1208px;margin:0 auto;padding:24px 20px 72px;font-family:var(--body);font-size:15px;line-height:1.5;color:var(--ink);-webkit-font-smoothing:antialiased}
.wd *{box-sizing:border-box}
.wd a{color:inherit}
.wd [hidden]{display:none!important}
.wd-banner{background:var(--banner);color:var(--banner-ink);border-radius:14px;padding:28px 32px;display:flex;flex-wrap:wrap;gap:22px 28px;align-items:flex-end;justify-content:space-between}
.wd-eyebrow{font:700 12px/1.3 var(--display);letter-spacing:.14em;text-transform:uppercase;color:var(--accent);margin:0 0 12px}
.wd-banner h1{font:700 30px/1.15 var(--display);letter-spacing:-.01em;margin:0 0 8px;color:#fff}
.wd-sub{margin:0;color:var(--banner-muted);font-size:14px}
.wd-asof{margin:14px 0 0;font-size:13px;color:var(--banner-muted)}
.wd-asof b{color:#fff;font-weight:600}
.wd-actions{display:flex;flex-wrap:wrap;gap:8px}
.wd-btn{display:inline-flex;align-items:center;height:36px;padding:0 14px;border-radius:8px;border:1px solid #3A3A3A;background:#242424;color:#fff!important;text-decoration:none;font:600 13px/1 var(--body);white-space:nowrap}
.wd-btn:hover{border-color:#6A6A6A}
.wd-btn-primary{background:var(--accent);border-color:var(--accent);color:var(--accent-ink)!important}
.wd-btn-primary:hover{border-color:#fff}
.wd-kpis{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:14px;margin:18px 0}
.wd-kpi{background:var(--surface);border:1px solid var(--line);border-radius:12px;padding:16px 14px 14px;display:flex;flex-direction:column;gap:9px;text-decoration:none;color:inherit;transition:border-color .15s,box-shadow .15s}
.wd-kpi:hover{border-color:var(--line-2);box-shadow:0 2px 12px rgba(0,0,0,.06)}
.wd-kpi-top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:6px 8px}
.wd-kpi-label{font:700 11px/1.2 var(--body);letter-spacing:.08em;text-transform:uppercase;color:var(--muted)}
.wd-tag{font:700 10px/1 var(--body);letter-spacing:.08em;text-transform:uppercase;color:#8A5200;background:var(--accent-soft);padding:5px 7px;border-radius:5px;white-space:nowrap}
.wd-tag.is-good{color:var(--good);background:var(--good-soft)}
.wd-tag.is-off{color:var(--neutral);background:var(--neutral-soft)}
.wd-kpi-num{font:700 32px/1.05 var(--display);letter-spacing:-.02em;margin:0}
.wd-kpi-num small{font:600 14px/1 var(--body);letter-spacing:0;color:var(--muted)}
.wd-kpi-num.is-text{font-size:22px;line-height:1.15;padding:5px 0 4px}
.wd-kpi-desc{font-size:13px;line-height:1.45;color:var(--ink-2);margin:0}
.wd-kpi-foot{margin-top:auto;padding-top:9px;border-top:1px solid var(--line);font-size:12px;line-height:1.45;color:var(--muted);display:flex;flex-direction:column;gap:2px}
.wd-off{color:var(--neutral)}
.wd-off:before{content:"";display:inline-block;width:7px;height:7px;border-radius:50%;border:1.5px dashed var(--neutral);margin-right:6px;vertical-align:0}
.wd-meter{display:flex;height:8px;border-radius:5px;overflow:hidden;background:var(--neutral-soft)}
.wd-meter i{display:block;height:100%}
.wd .m-good{background:var(--good)}
.wd .m-warn{background:#D9A21B}
.wd .m-accent{background:var(--accent)}
.wd .m-admin{background:var(--admin)}
.wd .m-ink{background:var(--ink-2)}
.wd-legend{display:flex;flex-wrap:wrap;gap:4px 12px;font-size:12px;color:var(--muted);margin:0}
.wd-legend span:before{content:"";display:inline-block;width:8px;height:8px;border-radius:2px;margin-right:5px;background:var(--neutral-soft);vertical-align:0}
.wd-legend .l-good:before{background:var(--good)}
.wd-legend .l-warn:before{background:#D9A21B}
.wd-legend .l-accent:before{background:var(--accent)}
.wd-legend .l-admin:before{background:var(--admin)}
.wd-legend .l-ink:before{background:var(--ink-2)}
.wd-heads{display:grid;grid-template-columns:1.2fr 1fr;gap:28px;background:var(--surface);border:1px solid var(--line);border-left:4px solid var(--accent);border-radius:12px;padding:20px 24px;margin:0 0 24px}
.wd-h2{font:700 12px/1.2 var(--display);letter-spacing:.1em;text-transform:uppercase;margin:0 0 12px;color:var(--ink)}
.wd-heads ul{margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:8px}
.wd-heads li{padding-left:16px;position:relative;font-size:14px;color:var(--ink-2)}
.wd-heads li:before{content:"";position:absolute;left:0;top:.58em;width:6px;height:6px;border-radius:50%;background:var(--accent)}
.wd-bars{display:flex;flex-direction:column;gap:11px}
.wd-bar-row{display:grid;grid-template-columns:118px 1fr 70px;gap:10px;align-items:center;font-size:13px}
.wd-bar-row .wd-meter{height:12px}
.wd-bar-row .num{text-align:right;color:var(--muted);font-variant-numeric:tabular-nums}
.wd-tabs{display:flex;gap:2px;border-bottom:1px solid var(--line-2);overflow-x:auto;scrollbar-width:none;margin:0 0 18px;scroll-margin-top:48px}
.wd-tabs::-webkit-scrollbar{display:none}
.wd-tab{appearance:none;-webkit-appearance:none;border:0;background:none;padding:12px 14px;font:600 14px/1.2 var(--body);color:var(--muted);cursor:pointer;border-bottom:3px solid transparent;margin-bottom:-1px;white-space:nowrap;display:flex;gap:8px;align-items:center}
.wd-tab:hover{color:var(--ink)}
.wd-tab[aria-selected=true]{color:var(--ink);border-bottom-color:var(--accent)}
.wd-tab .n{font:700 11px/1 var(--body);background:var(--neutral-soft);color:var(--neutral);padding:4px 7px;border-radius:10px}
.wd-tab[aria-selected=true] .n{background:var(--ink);color:#fff}
.wd-tab:focus-visible{outline:2px solid var(--admin);outline-offset:-2px;border-radius:6px}
.wd-panel{display:flex;flex-direction:column;gap:18px}
.wd-card{background:var(--surface);border:1px solid var(--line);border-radius:12px;padding:18px 20px}
.wd-card h3{font:700 16px/1.3 var(--display);margin:0 0 4px}
.wd-lead{margin:0 0 14px;font-size:13px;color:var(--muted)}
.wd-note{background:var(--surface-2);border:1px dashed var(--line-2);border-radius:10px;padding:12px 14px;font-size:13px;color:var(--ink-2);margin:0}
.wd-note b{color:var(--ink)}
.wd-note.is-warn{background:var(--warn-soft);border:1px solid #EBD39A;color:#5C3D00}
.wd-note.is-crit{background:var(--crit-soft);border:1px solid #F1BDB7;color:#7A1A14}
.wd-note a{font-weight:600}
.wd-grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:18px;align-items:start}
.wd-tw{overflow-x:auto;-webkit-overflow-scrolling:touch}
.wd-table{width:100%;border-collapse:collapse;font-size:14px}
.wd-table th{font:700 11px/1.2 var(--body);letter-spacing:.06em;text-transform:uppercase;color:var(--muted);text-align:left;padding:8px 10px;border-bottom:1px solid var(--line-2);white-space:nowrap}
.wd-table td{padding:10px;border-bottom:1px solid var(--line);vertical-align:top}
.wd-table tr:last-child td{border-bottom:0}
.wd-table th:first-child,.wd-table td:first-child{padding-left:0}
.wd-table th:last-child,.wd-table td:last-child{padding-right:0}
.wd-table .num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
.wd-table a{color:var(--admin);text-decoration:none;font-weight:600}
.wd-table a:hover{text-decoration:underline}
.wd-table .nw{white-space:nowrap}
.wd-table tr.wd-grp th{padding:18px 10px 6px 0;font:700 13px/1.3 var(--display);letter-spacing:0;text-transform:none;color:var(--ink);border-bottom:1px solid var(--line-2)}
.wd-table tr.wd-grp th.num{text-align:right;padding-right:10px}
.wd-table tr.wd-grp th span{font:500 12px var(--body);color:var(--muted)}
.wd-table tbody tr.wd-grp:first-child th{padding-top:6px}
.wd-muted{color:var(--muted)}
.wd-empty{margin:0;font-size:14px;color:var(--muted)}
.wd-pill{display:inline-block;font:700 11px/1 var(--body);padding:5px 8px;border-radius:999px;white-space:nowrap}
.wd .p-good{background:var(--good-soft);color:var(--good)}
.wd .p-warn{background:var(--warn-soft);color:var(--warn)}
.wd .p-crit{background:var(--crit-soft);color:var(--crit)}
.wd .p-admin{background:var(--admin-soft);color:var(--admin)}
.wd .p-neutral{background:var(--neutral-soft);color:var(--neutral)}
.wd-sizes{display:flex;flex-direction:column;gap:18px}
.wd-size-h{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:baseline;gap:4px 12px;font-size:13px;color:var(--muted);margin:0 0 8px}
.wd-size-h strong{font:700 14px/1.2 var(--display);color:var(--ink)}
.wd-chips{display:grid;grid-template-columns:repeat(auto-fill,minmax(64px,1fr));gap:6px;margin:0;padding:0;list-style:none}
.wd-chip{border-radius:8px;padding:7px 6px 6px;text-align:center;font:700 12px/1.1 var(--body);border:1px solid var(--line);background:var(--surface);color:var(--ink-2)}
.wd-chip span{display:block;font:500 10px/1.25 var(--body);color:var(--muted);margin-top:3px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.wd-chip.s-sold{background:var(--good-soft);border-color:#B5DCC4;color:var(--good)}
.wd-chip.s-sold span{color:#2F6B48}
.wd-chip.s-hold{background:var(--warn-soft);border-color:#EBD39A;color:var(--warn)}
.wd-chip.s-hold span{color:#7A5A12}
.wd-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
.wd-stat{background:var(--surface);border:1px solid var(--line);border-radius:10px;padding:12px 14px}
.wd-stat b{display:block;font:700 24px/1.1 var(--display)}
.wd-stat span{font-size:12px;color:var(--muted)}
.wd-catbar{display:block;height:8px;border-radius:4px;background:var(--neutral-soft);min-width:70px;position:relative;overflow:hidden}
.wd-catbar i{position:absolute;left:0;top:0;bottom:0;background:var(--accent);border-radius:4px}
.wd-partner{display:flex;flex-wrap:wrap;gap:10px 18px;align-items:center;justify-content:space-between}
.wd-partner strong{font:700 20px/1.2 var(--display)}
.wd-dates{list-style:none;margin:0;padding:0}
.wd-dates li{display:grid;grid-template-columns:170px minmax(0,1fr) auto;gap:6px 18px;padding:14px 0;border-bottom:1px solid var(--line);align-items:center}
.wd-dates li:first-child{padding-top:4px}
.wd-dates li:last-child{border-bottom:0;padding-bottom:4px}
.wd-dates .d{font:700 14px/1.3 var(--display)}
.wd-dates .t{font-weight:600}
.wd-dates .w{display:block;font-size:13px;color:var(--muted)}
.wd-dates li.is-past{opacity:.55}
.wd-connect{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.wd-connect .wd-card p{margin:0;font-size:14px;color:var(--ink-2)}
.wd-connect .wd-card h3{display:flex;justify-content:space-between;gap:10px;align-items:flex-start}
.wd-needs{margin-top:12px!important;padding-top:10px;border-top:1px solid var(--line);font-size:13px!important}
.wd-foot{margin:28px 0 0;font-size:12px;color:var(--muted);text-align:center}
@media (max-width:1100px){.wd-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (max-width:860px){.wd-heads,.wd-grid2{grid-template-columns:minmax(0,1fr)}.wd-heads{gap:20px}}
@media (max-width:760px){.wd-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.wd-connect{grid-template-columns:minmax(0,1fr)}.wd-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (max-width:600px){
	.wd{padding:12px 12px 56px;font-size:14px}
	.wd-banner{padding:22px 18px;border-radius:12px}
	.wd-banner h1{font-size:23px}
	.wd-actions{gap:6px}
	.wd-btn{height:34px;padding:0 11px;font-size:12px}
	.wd-kpis{grid-template-columns:minmax(0,1fr);gap:10px;margin:12px 0}
	.wd-heads{padding:16px 16px 18px}
	.wd-card{padding:16px}
	.wd-bar-row{grid-template-columns:76px 1fr 58px}
	.wd-dates li{grid-template-columns:minmax(0,1fr) auto}
	.wd-dates .d{grid-column:1/-1}
	.wd-table{font-size:13px}
	.wd-hide-s{display:none}
}
</style>

<div class="wd" id="wd">

	<header class="wd-banner">
		<div>
			<p class="wd-eyebrow">Weekend 2027<?php echo null !== $expo_d && $expo_d > 0 ? ' · ' . esc_html( $plural( $expo_d, 'day' ) ) . ' to the Expo' : ''; ?></p>
			<h1>ATFA Flooring Industry Weekend</h1>
			<p class="wd-sub">Expo, awards, sponsors and the breakfast in one place. 20 to 22 May 2027, Sydney Olympic Park.</p>
			<p class="wd-asof">Data as at <b><?php echo esc_html( $fmt( 'l j F Y, g:i a', $now ) ); ?></b> · <?php echo esc_html( $sheet_line ); ?></p>
		</div>
		<nav class="wd-actions" aria-label="Dashboard links">
			<?php foreach ( $links as $l ) : ?>
				<a class="wd-btn<?php echo ! empty( $l['primary'] ) ? ' wd-btn-primary' : ''; ?>" href="<?php echo esc_url( $l['url'] ); ?>"<?php echo ! empty( $l['new'] ) ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $l['label'] ); ?></a>
			<?php endforeach; ?>
		</nav>
	</header>

	<section class="wd-kpis" aria-label="The weekend at a glance">

		<?php // Expo stands. ?>
		<a class="wd-kpi" href="#stands" data-go="stands">
			<div class="wd-kpi-top"><span class="wd-kpi-label">Expo stands</span><span class="wd-tag<?php echo $st['counts']['available'] ? '' : ' is-good'; ?>"><?php echo $st['counts']['available'] ? 'Selling' : 'Sold out'; ?></span></div>
			<p class="wd-kpi-num"><?php echo (int) $st['counts']['sold']; ?> <small>of <?php echo (int) $st['total']; ?> sold</small></p>
			<div class="wd-meter" role="img" aria-label="<?php echo esc_attr( $st['counts']['sold'] . ' sold, ' . $st['counts']['hold'] . ' on hold, ' . $st['counts']['available'] . ' for sale' ); ?>"><i class="m-good" style="width:<?php echo esc_attr( $pct( $st['counts']['sold'], $st['total'] ) ); ?>%"></i><i class="m-warn" style="width:<?php echo esc_attr( $pct( $st['counts']['hold'], $st['total'] ) ); ?>%"></i></div>
			<p class="wd-kpi-desc"><?php echo esc_html( atfa_wd_money( $st['value']['sold'] ) ); ?> sold · <?php echo esc_html( atfa_wd_money( $st['value']['available'] + $st['value']['hold'] ) ); ?> still to sell (excl. GST)</p>
			<div class="wd-kpi-foot">
				<span><?php echo (int) $st['counts']['hold']; ?> on hold · <?php echo (int) $st['counts']['available']; ?> for sale</span>
				<span class="wd-off">Paid or unpaid: not connected yet</span>
			</div>
		</a>

		<?php // Awards entries. ?>
		<a class="wd-kpi" href="#entries" data-go="entries">
			<?php if ( empty( $aw['ok'] ) ) : ?>
				<div class="wd-kpi-top"><span class="wd-kpi-label">Awards entries</span></div>
				<p class="wd-kpi-desc">Entries aren't available on this site.</p>
			<?php else : ?>
				<?php
				$tag = 'before' === $aw['phase'] ? 'Not open' : ( 'open' === $aw['phase'] ? 'Open' : 'Closed' );
				?>
				<div class="wd-kpi-top"><span class="wd-kpi-label">Awards entries</span><span class="wd-tag<?php echo 'open' === $aw['phase'] ? ' is-good' : ( 'closed' === $aw['phase'] ? ' is-off' : '' ); ?>"><?php echo esc_html( $tag ); ?></span></div>
				<p class="wd-kpi-num"><?php echo (int) $aw['entries']; ?> <small><?php echo 1 === (int) $aw['entries'] ? 'entry' : 'entries'; ?></small></p>
				<?php if ( $aw['entries'] ) : ?>
					<div class="wd-meter" role="img" aria-label="<?php echo esc_attr( $aw['streams']['member'] . ' member voted, ' . $aw['streams']['panel'] . ' expert panel, ' . $aw['streams']['excellence'] . ' excellence' ); ?>"><i class="m-accent" style="width:<?php echo esc_attr( $pct( $aw['streams']['member'], $aw['entries'] ) ); ?>%"></i><i class="m-admin" style="width:<?php echo esc_attr( $pct( $aw['streams']['panel'], $aw['entries'] ) ); ?>%"></i><i class="m-ink" style="width:<?php echo esc_attr( $pct( $aw['streams']['excellence'], $aw['entries'] ) ); ?>%"></i></div>
				<?php endif; ?>
				<p class="wd-kpi-desc">
					<?php
					if ( 'before' === $aw['phase'] ) {
						echo esc_html( 'Open ' . atfa_ae_date( 'D j M', atfa_ae_ts( atfa_ae_config()['open'] ) ) . ' (in ' . $plural( $aw['open_days'], 'day' ) . '), close ' . atfa_ae_date( 'D j M', atfa_ae_ts( atfa_ae_config()['close'] ) ) . '.' );
					} elseif ( 'open' === $aw['phase'] ) {
						echo esc_html( 'From ' . $plural( $aw['business'], 'business', 'businesses' ) . ' · closes ' . atfa_ae_date( 'D j M', atfa_ae_ts( atfa_ae_config()['close'] ) ) . ( $aw['close_days'] >= 0 ? ' (' . $plural( $aw['close_days'], 'day' ) . ')' : '' ) );
					} else {
						echo esc_html( 'From ' . $plural( $aw['business'], 'business', 'businesses' ) . ' · entries have closed' );
					}
					?>
				</p>
				<div class="wd-kpi-foot">
					<span><?php echo esc_html( count( $aw['review'] ) . ' to check · ' . $plural( $aw['drafts'], 'draft' ) . ' not submitted' ); ?></span>
					<span><?php echo esc_html( $plural( $aw['tests'], 'staff test' ) . ', not counted' ); ?></span>
				</div>
			<?php endif; ?>
		</a>

		<?php // Category sponsors. ?>
		<a class="wd-kpi" href="#sponsors" data-go="sponsors">
			<?php if ( empty( $sp['ok'] ) ) : ?>
				<div class="wd-kpi-top"><span class="wd-kpi-label">Sponsors</span></div>
				<p class="wd-kpi-desc">Sponsorship isn't available on this site.</p>
			<?php else : ?>
				<div class="wd-kpi-top"><span class="wd-kpi-label">Sponsors</span><span class="wd-tag<?php echo $sp['counts']['available'] ? '' : ' is-good'; ?>"><?php echo $sp['counts']['available'] ? 'Selling' : 'All secured'; ?></span></div>
				<p class="wd-kpi-num"><?php echo (int) $sp['counts']['taken']; ?> <small>of <?php echo (int) $sp['total']; ?> categories</small></p>
				<div class="wd-meter" role="img" aria-label="<?php echo esc_attr( $sp['counts']['taken'] . ' secured, ' . $sp['counts']['hold'] . ' on hold, ' . $sp['counts']['available'] . ' open' ); ?>"><i class="m-good" style="width:<?php echo esc_attr( $pct( $sp['counts']['taken'], $sp['total'] ) ); ?>%"></i><i class="m-warn" style="width:<?php echo esc_attr( $pct( $sp['counts']['hold'], $sp['total'] ) ); ?>%"></i></div>
				<p class="wd-kpi-desc"><?php echo esc_html( atfa_wd_money( $sp['value'] ) . ' inc GST booked · ' . $sp['counts']['hold'] . ' on hold · ' . $sp['counts']['available'] . ' open' ); ?></p>
				<div class="wd-kpi-foot">
					<span><?php echo esc_html( 'Logos in: ' . $sp['logos'] . ' of ' . $sp['counts']['taken'] . ' · ' . $plural( count( $sp['open'] ), 'request' ) . ' waiting' ); ?></span>
					<span class="wd-off">Paid or unpaid: not connected yet</span>
				</div>
			<?php endif; ?>
		</a>

		<?php // Ladies Breakfast. ?>
		<a class="wd-kpi" href="#breakfast" data-go="breakfast">
			<?php if ( empty( $bk['ok'] ) ) : ?>
				<div class="wd-kpi-top"><span class="wd-kpi-label">Ladies Breakfast</span></div>
				<p class="wd-kpi-desc">The breakfast isn't on this site.</p>
			<?php else : ?>
				<?php $bk_open = ! empty( $bkinfo['rsvp']['open'] ); ?>
				<div class="wd-kpi-top"><span class="wd-kpi-label">Ladies Breakfast</span><span class="wd-tag<?php echo $bk['published'] && $bk_open ? ' is-good' : ' is-off'; ?>" title="<?php echo esc_attr( $bk['published'] ? ( $bk_open ? 'Reservations are open' : 'Reservations are closed' ) : 'The breakfast page is still private' ); ?>"><?php echo $bk['published'] ? ( $bk_open ? 'Open' : 'Closed' ) : 'Private'; ?></span></div>
				<p class="wd-kpi-num"><?php echo (int) $bk['seats']; ?> <small>of <?php echo (int) $bk['places']; ?> seats</small></p>
				<div class="wd-meter" role="img" aria-label="<?php echo esc_attr( $bk['seats'] . ' of ' . $bk['places'] . ' seats reserved' ); ?>"><i class="m-accent" style="width:<?php echo esc_attr( $pct( $bk['seats'], $bk['places'] ) ); ?>%"></i></div>
				<p class="wd-kpi-desc"><?php echo esc_html( $plural( count( $bk['rsvps'] ), 'reservation' ) . ' · ' . max( 0, $bk['places'] - $bk['seats'] ) . ' places left' ); ?></p>
				<div class="wd-kpi-foot">
					<span><?php echo esc_html( $plural( $bk['sponsors'], 'sponsor' ) . ' confirmed · ' . $plural( count( $bk['enquiries'] ), 'enquiry', 'enquiries' ) ); ?></span>
					<span>Saturday 22 May, morning</span>
				</div>
			<?php endif; ?>
		</a>

		<?php // Awards dinner. ?>
		<?php $sp_tix = ! empty( $sp['ok'] ) ? $sp['counts']['taken'] * $per : null; ?>
		<a class="wd-kpi" href="#connect" data-go="connect">
			<div class="wd-kpi-top"><span class="wd-kpi-label">Awards dinner</span><span class="wd-tag<?php echo '' === $tickets ? ' is-off' : ' is-good'; ?>" title="<?php echo esc_attr( '' === $tickets ? 'Tickets are not on sale yet' : 'Tickets are on sale' ); ?>"><?php echo '' === $tickets ? 'Not open' : 'On sale'; ?></span></div>
			<?php if ( null === $sp_tix ) : ?>
				<p class="wd-kpi-num is-text"><?php echo '' === $tickets ? 'Not on sale yet' : 'On sale'; ?></p>
			<?php else : ?>
				<p class="wd-kpi-num"><?php echo (int) $sp_tix; ?> <small>sponsor tickets</small></p>
			<?php endif; ?>
			<p class="wd-kpi-desc"><?php echo '' === $tickets ? 'Ticket sales aren\'t open yet.' : 'Tickets are on sale.'; ?> Saturday 22 May, Novotel Sydney Olympic Park.</p>
			<div class="wd-kpi-foot">
				<?php if ( null !== $sp_tix ) : ?>
					<span><?php echo esc_html( $per . ' with each category sponsorship' ); ?></span>
				<?php endif; ?>
				<span class="wd-off">Ticket sales: not connected yet</span>
			</div>
		</a>

	</section>

	<section class="wd-heads" aria-label="Heads-up">
		<div>
			<h2 class="wd-h2">Heads-up</h2>
			<ul>
				<?php foreach ( $heads as $line ) : ?>
					<li><?php echo esc_html( $line ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<div>
			<h2 class="wd-h2">Stands by size</h2>
			<div class="wd-bars">
				<?php foreach ( $st['sizes'] as $size ) : ?>
					<div class="wd-bar-row">
						<span><?php echo esc_html( $size['label'] ); ?></span>
						<div class="wd-meter" role="img" aria-label="<?php echo esc_attr( $size['label'] . ': ' . $size['sold'] . ' sold, ' . $size['hold'] . ' on hold, ' . $size['available'] . ' for sale' ); ?>"><i class="m-good" style="width:<?php echo esc_attr( $pct( $size['sold'], $size['total'] ) ); ?>%"></i><i class="m-warn" style="width:<?php echo esc_attr( $pct( $size['hold'], $size['total'] ) ); ?>%"></i></div>
						<span class="num"><?php echo (int) $size['sold']; ?> of <?php echo (int) $size['total']; ?></span>
					</div>
				<?php endforeach; ?>
				<p class="wd-legend"><span class="l-good">Sold</span><span class="l-warn">On hold</span><span>For sale</span></p>
			</div>
		</div>
	</section>

	<div class="wd-tabs" id="wd-tabs" role="tablist" aria-label="Weekend sections">
		<?php foreach ( $tabs as $key => $t ) : ?>
			<button type="button" class="wd-tab" role="tab" id="wd-t-<?php echo esc_attr( $key ); ?>" data-tab="<?php echo esc_attr( $key ); ?>" aria-controls="wd-p-<?php echo esc_attr( $key ); ?>" aria-selected="<?php echo $first === $key ? 'true' : 'false'; ?>" tabindex="<?php echo $first === $key ? '0' : '-1'; ?>"><?php echo esc_html( $t[0] ); ?> <span class="n"><?php echo esc_html( $t[1] ); ?></span></button>
		<?php endforeach; ?>
	</div>

	<?php /* ------------------------------------------------------------ Expo stands */ ?>
	<section class="wd-panel" role="tabpanel" id="wd-p-stands" aria-labelledby="wd-t-stands"<?php echo 'stands' === $first ? '' : ' hidden'; ?>>
		<?php if ( ! $st['ok'] ) : ?>
			<p class="wd-note is-crit"><b>The stand sheet can't be read.</b> Every stand shows as for sale until it answers. Check the sheet's Website tab is still published to the web, then press Refresh.</p>
		<?php elseif ( 'stale' === $st['source'] ) : ?>
			<p class="wd-note is-warn"><b>The stand sheet didn't answer just now.</b> These are the stands as at <?php echo esc_html( $fmt( 'j M, g:i a', $st_ts ) ); ?>. Press Refresh to try again.</p>
		<?php endif; ?>
		<?php if ( $st['stray'] ) : ?>
			<p class="wd-note is-warn"><b>On the sheet but not on the floor plan:</b> <?php echo esc_html( implode( ', ', $st['stray'] ) ); ?>. Check those stand numbers on the sheet's Website tab.</p>
		<?php endif; ?>

		<div class="wd-card">
			<h3>Hall 5 floor plan</h3>
			<p class="wd-lead"><?php echo esc_html( $st['total'] . ' stands' . ( $st['layout'] ? ' · ' . $st['layout'] : '' ) . '. Prices exclude GST.' ); ?></p>
			<div class="wd-sizes">
				<?php foreach ( $st['sizes'] as $sk => $size ) : ?>
					<div>
						<p class="wd-size-h"><span><strong><?php echo esc_html( $size['label'] ); ?></strong> · <?php echo esc_html( atfa_wd_money( $size['price'] ) ); ?> each</span><span><?php echo esc_html( $size['sold'] . ' sold · ' . $size['hold'] . ' on hold · ' . $size['available'] . ' for sale' ); ?></span></p>
						<ul class="wd-chips">
							<?php foreach ( $st['stands'] as $s ) : ?>
								<?php
								if ( $s['size'] !== $sk ) {
									continue;
								}
								$label = 'sold' === $s['status'] ? ( '' !== $s['name'] ? $s['name'] : 'Sold' ) : ( 'hold' === $s['status'] ? 'On hold' : 'For sale' );
								?>
								<li class="wd-chip s-<?php echo esc_attr( $s['status'] ); ?>" title="<?php echo esc_attr( $s['id'] . ' · ' . $s['label'] . ' · ' . atfa_wd_money( $s['price'] ) . ' · ' . $label ); ?>"><?php echo esc_html( $s['id'] ); ?><span><?php echo esc_html( $label ); ?></span></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="wd-card">
			<h3>Sold and on hold</h3>
			<?php
			$taken = array_values( array_filter( $st['stands'], function ( $s ) {
				return 'available' !== $s['status'];
			} ) );
			usort( $taken, function ( $a, $b ) {
				if ( $a['status'] !== $b['status'] ) {
					return 'sold' === $a['status'] ? -1 : 1;
				}
				return strnatcmp( $a['id'], $b['id'] );
			} );
			?>
			<?php if ( ! $taken ) : ?>
				<p class="wd-empty">No stands are sold or on hold yet.</p>
			<?php else : ?>
				<p class="wd-lead"><?php echo esc_html( $st['counts']['sold'] . ' sold for ' . atfa_wd_money( $st['value']['sold'] ) . ', ' . $st['counts']['hold'] . ' on hold worth ' . atfa_wd_money( $st['value']['hold'] ) . ' (excl. GST).' ); ?></p>
				<div class="wd-tw">
					<table class="wd-table">
						<thead><tr><th>Stand</th><th class="wd-hide-s">Size</th><th class="num">Price</th><th>Status</th><th>Exhibitor</th></tr></thead>
						<tbody>
							<?php foreach ( $taken as $s ) : ?>
								<tr>
									<td class="nw"><strong><?php echo esc_html( $s['id'] ); ?></strong></td>
									<td class="nw wd-hide-s"><?php echo esc_html( $s['label'] ); ?></td>
									<td class="num"><?php echo esc_html( atfa_wd_money( $s['price'] ) ); ?></td>
									<td><span class="wd-pill <?php echo 'sold' === $s['status'] ? 'p-good' : 'p-warn'; ?>"><?php echo 'sold' === $s['status'] ? 'Sold' : 'On hold'; ?></span></td>
									<td><?php echo '' !== $s['name'] ? esc_html( $s['name'] ) : '<span class="wd-muted">' . ( 'hold' === $s['status'] ? 'On the stand sheet' : 'No name on the sheet' ) . '</span>'; ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>

		<p class="wd-note"><b>Paid or unpaid isn't here yet.</b> Stand payments are in the Paid column on the sheet's Master tab, which the website can't read. <a href="#connect" data-go="connect">What it needs</a></p>
	</section>

	<?php /* ------------------------------------------------------------ Awards entries */ ?>
	<section class="wd-panel" role="tabpanel" id="wd-p-entries" aria-labelledby="wd-t-entries" hidden>
		<?php if ( empty( $aw['ok'] ) ) : ?>
			<p class="wd-note">Awards entries aren't available on this site.</p>
		<?php else : ?>
			<?php if ( 'before' === $aw['phase'] ) : ?>
				<p class="wd-note"><b>Entries open <?php echo esc_html( $aw['open'] ); ?></b> and close <?php echo esc_html( $aw['close'] ); ?>. Until then only staff test entries come in (<?php echo (int) $aw['tests']; ?> so far), and they aren't counted here.</p>
			<?php elseif ( 'open' === $aw['phase'] ) : ?>
				<p class="wd-note"><b>Entries are open</b> and close <?php echo esc_html( $aw['close'] ); ?>.<?php echo $aw['page_live'] ? '' : ' The entry page is still private, so only staff can reach it.'; ?></p>
			<?php else : ?>
				<p class="wd-note"><b>Entries closed</b> <?php echo esc_html( $aw['close'] ); ?>.</p>
			<?php endif; ?>

			<div class="wd-stats">
				<div class="wd-stat"><b><?php echo (int) $aw['streams']['member']; ?></b><span>Member voted</span></div>
				<div class="wd-stat"><b><?php echo (int) $aw['streams']['panel']; ?></b><span>Expert panel</span></div>
				<div class="wd-stat"><b><?php echo (int) $aw['streams']['excellence']; ?></b><span>Excellence nominations</span></div>
				<div class="wd-stat"><b><?php echo (int) $aw['newcomers']; ?></b><span>Newcomers ticked</span></div>
			</div>

			<div class="wd-grid2">
				<div class="wd-card">
					<h3>By category</h3>
					<p class="wd-lead"><?php echo esc_html( 'Submitted entries, from ' . $plural( $aw['business'], 'business', 'businesses' ) . '.' ); ?></p>
					<?php
					$max = 1;
					foreach ( $aw['cats'] as $c ) {
						$max = max( $max, (int) $c['n'] );
					}
					?>
					<div class="wd-tw">
						<table class="wd-table">
							<tbody>
								<?php $last = null; ?>
								<?php foreach ( $aw['cats'] as $c ) : ?>
									<?php if ( $c['stream'] !== $last ) : ?>
										<?php $last = $c['stream']; ?>
										<tr class="wd-grp"><th scope="colgroup"><?php echo esc_html( $stream( $c['stream'] ) ); ?></th><th class="num"><?php echo (int) ( isset( $aw['streams'][ $c['stream'] ] ) ? $aw['streams'][ $c['stream'] ] : 0 ); ?></th><th class="wd-hide-s" style="width:30%"></th></tr>
									<?php endif; ?>
									<tr>
										<td><?php echo esc_html( $c['name'] ); ?></td>
										<td class="num"><?php echo (int) $c['n']; ?></td>
										<td class="wd-hide-s"><span class="wd-catbar"><i style="width:<?php echo esc_attr( $pct( $c['n'], $max ) ); ?>%"></i></span></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>

				<div class="wd-panel">
					<div class="wd-card">
						<h3>To check</h3>
						<?php if ( ! $aw['review'] ) : ?>
							<p class="wd-empty">Nothing to check<?php echo $aw['entries'] ? '' : ' yet'; ?>.</p>
						<?php else : ?>
							<p class="wd-lead">Entries the checks flagged. The first flag on each is shown; open the entry for the rest.</p>
							<div class="wd-tw">
								<table class="wd-table">
									<thead><tr><th>Entry</th><th>What to check</th></tr></thead>
									<tbody>
										<?php foreach ( array_slice( $aw['review'], 0, 15 ) as $r ) : ?>
											<?php $e = $r['entry']; ?>
											<tr>
												<td class="nw"><a href="<?php echo esc_url( add_query_arg( 'entry', $e['id'], $aw['admin'] ) ); ?>"><?php echo esc_html( $e['code'] ? $e['code'] : 'Entry #' . $e['id'] ); ?></a><br><span class="wd-muted"><?php echo esc_html( isset( $e['member']['business'] ) ? $e['member']['business'] : '' ); ?></span></td>
												<td><?php echo esc_html( $r['flag'] ); ?></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endif; ?>
					</div>

					<div class="wd-card">
						<h3>Latest entries</h3>
						<?php if ( ! $aw['latest'] ) : ?>
							<p class="wd-empty">No entries yet.</p>
						<?php else : ?>
							<div class="wd-tw">
								<table class="wd-table">
									<thead><tr><th>Entry</th><th>Project</th><th class="wd-hide-s">Submitted</th></tr></thead>
									<tbody>
										<?php foreach ( $aw['latest'] as $e ) : ?>
											<tr>
												<td class="nw"><a href="<?php echo esc_url( add_query_arg( 'entry', $e['id'], $aw['admin'] ) ); ?>"><?php echo esc_html( $e['code'] ? $e['code'] : 'Entry #' . $e['id'] ); ?></a></td>
												<td><?php echo esc_html( atfa_ae_entry_name( $e ) ); ?><br><span class="wd-muted"><?php echo esc_html( isset( $e['member']['business'] ) ? $e['member']['business'] : '' ); ?></span></td>
												<td class="wd-hide-s nw wd-muted"><?php echo $e['submitted'] ? esc_html( atfa_ae_date( 'j M, g:i a', $e['submitted'] ) ) : ''; ?></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<p class="wd-note"><b>Votes and judging come later.</b> Member voting runs 12 April to 2 May 2027, with the expert panel judging at the same time. The counts show here once voting is set up.</p>
		<?php endif; ?>
	</section>

	<?php /* ------------------------------------------------------------ Category sponsors */ ?>
	<section class="wd-panel" role="tabpanel" id="wd-p-sponsors" aria-labelledby="wd-t-sponsors" hidden>
		<?php if ( empty( $sp['ok'] ) ) : ?>
			<p class="wd-note">Sponsorship isn't available on this site.</p>
		<?php else : ?>
			<?php if ( $sp['partner'] ) : ?>
				<div class="wd-card wd-partner">
					<div>
						<p class="wd-h2" style="margin:0 0 6px"><?php echo esc_html( $sp['partner']['role'] ); ?></p>
						<strong><?php echo esc_html( $sp['partner']['name'] ); ?></strong>
						<p class="wd-lead" style="margin:4px 0 0">Presents the Expo &amp; Conference and the Awards, and sponsors Floor of the Year.</p>
					</div>
					<span class="wd-pill <?php echo $sp['partner']['public'] ? 'p-good' : 'p-neutral'; ?>"><?php echo $sp['partner']['public'] ? 'Shown on the site' : 'Staff only on the site for now'; ?></span>
				</div>
			<?php endif; ?>

			<div class="wd-card">
				<h3>Award categories</h3>
				<p class="wd-lead"><?php echo esc_html( $sp['total'] . ' categories at ' . $sp['price_txt'] . ' each · ' . $sp['counts']['taken'] . ' secured (' . atfa_wd_money( $sp['value'] ) . '), ' . $sp['counts']['hold'] . ' on hold, ' . $sp['counts']['available'] . ' open' . ( $sp['companies'] ? ' · ' . $plural( $sp['companies'], 'company', 'companies' ) : '' ) . '.' ); ?></p>
				<div class="wd-tw">
					<table class="wd-table">
						<thead><tr><th>Category</th><th>Status</th><th>Sponsor</th><th>Logo</th></tr></thead>
						<tbody>
							<?php $last = null; ?>
							<?php foreach ( $sp['rows'] as $r ) : ?>
								<?php if ( $r['stream'] !== $last ) : ?>
									<?php
									$last = $r['stream'];
									$g    = isset( $sp['streams'][ $r['stream'] ] ) ? $sp['streams'][ $r['stream'] ] : array( 'taken' => 0, 'total' => 0 );
									?>
									<tr class="wd-grp"><th colspan="4" scope="colgroup"><?php echo esc_html( $stream( $r['stream'] ) ); ?> <span>· <?php echo esc_html( $g['taken'] . ' of ' . $g['total'] . ' secured' ); ?></span></th></tr>
								<?php endif; ?>
								<?php
								$pill = 'taken' === $r['status'] ? array( 'p-good', 'Secured' ) : ( 'hold' === $r['status'] ? array( 'p-warn', 'On hold' ) : array( 'p-neutral', 'Open' ) );
								if ( 'taken' !== $r['status'] ) {
									$logo = '';
								} elseif ( ! $r['logo'] ) {
									$logo = '<span class="wd-pill p-warn">Missing</span>';
								} else {
									$logo = $r['live'] ? '<span class="wd-pill p-good">On the site</span>' : '<span class="wd-pill p-admin">Staff only</span>';
								}
								?>
								<tr>
									<td><?php echo esc_html( $r['name'] ); ?></td>
									<td><span class="wd-pill <?php echo esc_attr( $pill[0] ); ?>"><?php echo esc_html( $pill[1] ); ?></span></td>
									<td><?php echo '' !== $r['sponsor'] ? esc_html( $r['sponsor'] ) : ''; ?></td>
									<td><?php echo $logo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup above ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>

			<div class="wd-card">
				<h3>Requests waiting</h3>
				<?php if ( ! $sp['open'] ) : ?>
					<p class="wd-empty">No requests waiting to be confirmed or released.</p>
				<?php else : ?>
					<p class="wd-lead">From the sponsorship page, not yet confirmed or released.</p>
					<div class="wd-tw">
						<table class="wd-table">
							<thead><tr><th>Company</th><th>Categories asked for</th><th class="wd-hide-s">Received</th></tr></thead>
							<tbody>
								<?php foreach ( $sp['open'] as $r ) : ?>
									<tr>
										<td><strong><?php echo esc_html( $r['company'] ); ?></strong></td>
										<td><?php echo esc_html( implode( ', ', $r['cats'] ) ); ?></td>
										<td class="wd-hide-s nw wd-muted"><?php echo esc_html( atfa_ae_date( 'j M, g:i a', $r['when'] ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>

			<p class="wd-note"><b>Paid or unpaid isn't here yet.</b> Sponsorship invoices are raised in EPOXY and paid in Xero. <a href="#connect" data-go="connect">What it needs</a></p>
		<?php endif; ?>
	</section>

	<?php /* ------------------------------------------------------------ Ladies Breakfast */ ?>
	<section class="wd-panel" role="tabpanel" id="wd-p-breakfast" aria-labelledby="wd-t-breakfast" hidden>
		<?php if ( empty( $bk['ok'] ) ) : ?>
			<p class="wd-note">The breakfast isn't on this site.</p>
		<?php else : ?>
			<?php
			$tiers  = isset( $bkinfo['sponsorship']['tiers'] ) ? $bkinfo['sponsorship']['tiers'] : array();
			$gold   = ! empty( $bkinfo['sponsors']['gold'] ) ? $bkinfo['sponsors']['gold']['name'] : '';
			$silver = array();
			foreach ( ! empty( $bkinfo['sponsors']['silver'] ) ? $bkinfo['sponsors']['silver'] : array() as $s ) {
				$silver[] = $s['name'];
			}
			?>
			<?php if ( ! $bk['published'] ) : ?>
				<p class="wd-note"><b>The breakfast page is still private.</b> Only staff can open it, so reservations so far are tests or staff.</p>
			<?php endif; ?>
			<div class="wd-grid2">
				<div class="wd-card">
					<h3>Seats</h3>
					<p class="wd-kpi-num" style="margin:8px 0 10px"><?php echo (int) $bk['seats']; ?> <small>of <?php echo (int) $bk['places']; ?> reserved</small></p>
					<div class="wd-meter"><i class="m-accent" style="width:<?php echo esc_attr( $pct( $bk['seats'], $bk['places'] ) ); ?>%"></i></div>
					<p class="wd-lead" style="margin:10px 0 0"><?php echo esc_html( $plural( count( $bk['rsvps'] ), 'reservation' ) . ' · ' . max( 0, $bk['places'] - $bk['seats'] ) . ' places left · test reservations not counted' ); ?></p>
				</div>
				<div class="wd-card">
					<h3>Sponsors</h3>
					<table class="wd-table">
						<tbody>
							<tr><td><?php echo esc_html( isset( $tiers['gold']['name'] ) ? $tiers['gold']['name'] : 'Gold Sponsor' ); ?></td><td><?php echo '' !== $gold ? esc_html( $gold ) : '<span class="wd-muted">Open</span>'; ?></td></tr>
							<tr><td><?php echo esc_html( isset( $tiers['silver']['name'] ) ? $tiers['silver']['name'] : 'Silver Sponsor' ); ?>s</td><td><?php echo $silver ? esc_html( implode( ', ', $silver ) ) : '<span class="wd-muted">None yet</span>'; ?><?php echo isset( $tiers['silver']['limit'] ) ? ' <span class="wd-muted">· ' . esc_html( count( $silver ) . ' of ' . (int) $tiers['silver']['limit'] ) . '</span>' : ''; ?></td></tr>
							<tr><td>Enquiries</td><td><?php echo esc_html( $plural( count( $bk['enquiries'] ), 'enquiry', 'enquiries' ) ); ?></td></tr>
						</tbody>
					</table>
				</div>
			</div>

			<div class="wd-card">
				<h3>Reservations</h3>
				<?php if ( ! $bk['rsvps'] ) : ?>
					<p class="wd-empty">No reservations yet.</p>
				<?php else : ?>
					<div class="wd-tw">
						<table class="wd-table">
							<thead><tr><th>Name</th><th>Business</th><th class="wd-hide-s">Guest</th><th class="num">Seats</th><th class="wd-hide-s">Reserved</th></tr></thead>
							<tbody>
								<?php foreach ( $bk['rsvps'] as $r ) : ?>
									<tr>
										<td><strong><?php echo esc_html( $r['name'] ); ?></strong></td>
										<td><?php echo esc_html( $r['business'] ); ?></td>
										<td class="wd-hide-s"><?php echo esc_html( $r['guest'] ); ?></td>
										<td class="num"><?php echo (int) $r['seats']; ?></td>
										<td class="wd-hide-s nw wd-muted"><?php echo esc_html( atfa_ae_date( 'j M, g:i a', $r['when'] ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( $bk['enquiries'] ) : ?>
				<div class="wd-card">
					<h3>Sponsor enquiries</h3>
					<div class="wd-tw">
						<table class="wd-table">
							<thead><tr><th>Business</th><th>Package</th><th class="wd-hide-s">Received</th></tr></thead>
							<tbody>
								<?php foreach ( $bk['enquiries'] as $r ) : ?>
									<tr>
										<td><strong><?php echo esc_html( $r['business'] ); ?></strong></td>
										<td><?php echo esc_html( $r['tier'] ); ?></td>
										<td class="wd-hide-s nw wd-muted"><?php echo esc_html( atfa_ae_date( 'j M, g:i a', $r['when'] ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</section>

	<?php /* ------------------------------------------------------------ Key dates */ ?>
	<section class="wd-panel" role="tabpanel" id="wd-p-dates" aria-labelledby="wd-t-dates" hidden>
		<div class="wd-card">
			<h3>The road to the weekend</h3>
			<p class="wd-lead">Awards dates are the proposed season dates on the awards pages.</p>
			<ul class="wd-dates">
				<?php foreach ( $dates as $d ) : ?>
					<?php
					$ts   = strtotime( $d['date'] . ' 12:00' );
					$days = $d['days'];
					if ( null === $days ) {
						$left = array( 'p-neutral', '' );
					} elseif ( $days > 0 ) {
						$left = array( $days <= 14 ? 'p-warn' : 'p-neutral', 'In ' . $plural( $days, 'day' ) );
					} elseif ( 0 === $days ) {
						$left = array( 'p-good', 'Today' );
					} else {
						$left = array( 'p-neutral', 'Done' );
					}
					?>
					<li class="<?php echo null !== $days && $days < 0 ? 'is-past' : ''; ?>">
						<span class="d"><?php echo esc_html( atfa_ae_date( 'D j M Y', $ts ) ); ?></span>
						<span><span class="t"><?php echo esc_html( $d['title'] ); ?></span><span class="w"><?php echo esc_html( $d['what'] ); ?></span></span>
						<?php if ( '' !== $left[1] ) : ?>
							<span class="wd-pill <?php echo esc_attr( $left[0] ); ?>"><?php echo esc_html( $left[1] ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</section>

	<?php /* ------------------------------------------------------------ Not connected yet */ ?>
	<section class="wd-panel" role="tabpanel" id="wd-p-connect" aria-labelledby="wd-t-connect" hidden>
		<p class="wd-note">These figures aren't on the website yet, so the dashboard can't show them. Each one needs a source first.</p>
		<div class="wd-connect">
			<div class="wd-card">
				<h3>Stand payments <span class="wd-pill p-neutral">Not connected</span></h3>
				<p>Paid or unpaid for each stand is in the Paid column on the stand sheet's Master tab. That tab is private, so the website can't read it.</p>
				<p class="wd-needs"><b>Needs:</b> a small script added to the stand sheet that sends the website only each stand number and whether it's paid, protected by a private key.</p>
			</div>
			<div class="wd-card">
				<h3>Sponsorship payments <span class="wd-pill p-neutral">Not connected</span></h3>
				<p>Category sponsorships are invoiced in EPOXY and paid in Xero. The website only knows which categories are secured.</p>
				<p class="wd-needs"><b>Needs:</b> a decision on the source. One option is a Paid tick on each category in Awards sponsorship, ticked when Xero shows the payment.</p>
			</div>
			<div class="wd-card">
				<h3>Dinner tickets <span class="wd-pill p-neutral">Not on sale</span></h3>
				<p>Tickets for the Awards Dinner on Saturday 22 May aren't on sale yet.<?php echo ! empty( $sp['ok'] ) ? esc_html( ' ' . ( $sp['counts']['taken'] * $per ) . ' tickets already come with category sponsorships.' ) : ''; ?></p>
				<p class="wd-needs"><b>Needs:</b> where tickets will be sold (EPOXY or a form on the website). Sales and seats can show here once that's set.</p>
			</div>
			<div class="wd-card">
				<h3>Votes and judging <span class="wd-pill p-neutral">From 12 April</span></h3>
				<p>Member voting runs 12 April to 2 May 2027, and the expert panel judges at the same time.</p>
				<p class="wd-needs"><b>Needs:</b> the voting and judging screens, still to be built. Their counts show here when they are.</p>
			</div>
		</div>
	</section>

	<p class="wd-foot">Staff only. Figures are worked out each time this page loads. Stands come from the stand sheet's Website tab, read at most every two minutes; Refresh reads it straight away.</p>
</div>

<script>
(function () {
	var root = document.getElementById('wd');
	if (!root) { return; }
	var tabs = [].slice.call(root.querySelectorAll('[role="tab"]'));
	var panels = [].slice.call(root.querySelectorAll('[role="tabpanel"]'));
	function show(id, focus) {
		var found = false;
		tabs.forEach(function (t) {
			var on = t.getAttribute('data-tab') === id;
			if (on) { found = true; }
		});
		if (!found) { return false; }
		tabs.forEach(function (t) {
			var on = t.getAttribute('data-tab') === id;
			t.setAttribute('aria-selected', on ? 'true' : 'false');
			t.tabIndex = on ? 0 : -1;
			if (on && focus) { t.focus(); }
			if (on && t.scrollIntoView && t.parentNode.scrollWidth > t.parentNode.clientWidth) {
				t.parentNode.scrollLeft = t.offsetLeft - 12;
			}
		});
		panels.forEach(function (p) { p.hidden = p.id !== 'wd-p-' + id; });
		return true;
	}
	function go(id, focus) {
		if (show(id, focus) && window.history && history.replaceState) {
			history.replaceState(null, '', '#' + id);
		}
	}
	tabs.forEach(function (t, i) {
		t.addEventListener('click', function () { go(t.getAttribute('data-tab')); });
		t.addEventListener('keydown', function (e) {
			var j = null;
			if (e.key === 'ArrowRight') { j = (i + 1) % tabs.length; }
			else if (e.key === 'ArrowLeft') { j = (i - 1 + tabs.length) % tabs.length; }
			else if (e.key === 'Home') { j = 0; }
			else if (e.key === 'End') { j = tabs.length - 1; }
			if (j !== null) { e.preventDefault(); go(tabs[j].getAttribute('data-tab'), true); }
		});
	});
	[].slice.call(root.querySelectorAll('[data-go]')).forEach(function (a) {
		a.addEventListener('click', function (e) {
			e.preventDefault();
			go(a.getAttribute('data-go'));
			var bar = document.getElementById('wd-tabs');
			if (bar && bar.scrollIntoView) { bar.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
		});
	});
	function fromHash() {
		var h = (location.hash || '').replace('#', '');
		if (h) { show(h); }
	}
	window.addEventListener('hashchange', fromHash);
	fromHash();
})();
</script>
