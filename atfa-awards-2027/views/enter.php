<?php
/**
 * The entry form at /awards/enter/, rendered by [atfa_awards_enter]. The steps are drawn by assets/js/enter.js from
 * the data in data-boot; this file decides who sees the form, and styles it in the awards page's blackout look.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$cfg     = atfa_ae_config();
$actor   = atfa_ae_actor();
$phase   = atfa_ae_phase();
$logo    = atfa_awards_img( 'atfa-logo-white.png' );
$pages   = get_option( 'atfa_awards_pages' );
$awards  = home_url( '/awards/' );
if ( is_array( $pages ) && ! empty( $pages['entries'] ) && ( 'publish' === get_post_status( (int) $pages['entries'] ) || atfa_awards_is_staff() ) ) {
	$awards = get_permalink( (int) $pages['entries'] );
}
$here    = atfa_ae_page_url();
$mymem   = 'https://www.atfa.com.au/my-membership/';
$contact = $cfg['reply_to'];
$view    = 'app';
if ( ! is_user_logged_in() ) {
	$view = 'login';
} elseif ( ! $actor['ok'] ) {
	$view = $actor['reason'];
} elseif ( ! $actor['test'] && 'before' === $phase ) {
	$view = 'before';
}
$boot = null;
if ( 'app' === $view ) {
	$list   = atfa_ae_entries_for( $actor['member']['key'] );
	$cats   = array_values( atfa_ae_cats() );
	$fields = array();
	foreach ( $cats as $c ) {
		$fields[ $c['key'] ] = atfa_ae_fields( $c['key'] );
	}
	$start = array(
		'cat'    => isset( $_GET['cat'] ) ? sanitize_key( wp_unslash( $_GET['cat'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		'stream' => isset( $_GET['stream'] ) ? sanitize_key( wp_unslash( $_GET['stream'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	);
	$boot  = array(
		'rest'         => esc_url_raw( rest_url( 'atfa-awards/v1/' ) ),
		'nonce'        => wp_create_nonce( 'wp_rest' ),
		'member'       => atfa_ae_member_public( $actor ),
		'entries'      => array_map( 'atfa_ae_public', $list ),
		'counts'       => (object) atfa_ae_counts( $list ),
		'cats'         => $cats,
		'fields'       => $fields,
		'streamLabels' => array( 'member' => 'Member voted', 'panel' => 'Expert panel', 'excellence' => 'Excellence' ),
		'perCategory'  => (int) $cfg['per_category'],
		'filesMb'      => (int) $cfg['files']['mb'],
		'close'        => atfa_ae_when( 'close' ),
		'phase'        => $phase,
		'locked'       => atfa_ae_can_change( $actor ),
		'terms'        => $cfg['terms_url'],
		'awards'       => $awards,
		'myMembership' => $mymem,
		'yearFrom'     => 2018,
		'yearTo'       => (int) atfa_ae_date( 'Y', time() ),
		'start'        => $start,
	);
}
?>
<style>
html{background:#0C0B0A !important}body{background:#0C0B0A !important;margin:0 !important;padding:0 !important}
.ae{min-height:100vh;box-sizing:border-box;background:#0C0B0A;color:#F4EFE7;font-family:'Montserrat',system-ui,sans-serif;-webkit-font-smoothing:antialiased;line-height:1.45;font-size:15px;padding-bottom:40px}
.ae *,.ae *:before,.ae *:after{box-sizing:border-box}
.ae a{color:#F8931F;text-decoration:none}.ae a:hover{color:#FFA640}
.ae p{margin:0}.ae h1,.ae h2{margin:0;color:#F4EFE7;font-weight:700}
.ae .disp{font-family:'Barlow Condensed','Arial Narrow',sans-serif;text-transform:uppercase;letter-spacing:.01em;line-height:.95;text-wrap:balance}
.ae .eyebrow{display:inline-flex;align-items:center;gap:6px;font-size:11px;letter-spacing:.14em;text-transform:uppercase;color:#B4A99A;font-weight:600}
.ae .eyebrow.or{color:#F8931F}.ae .eyebrow.ok{color:#5BBF7A}
.ae .btn{display:inline-flex;align-items:center;justify-content:center;gap:10px;min-height:52px;padding:0 24px;border-radius:6px;font-weight:600;font-size:15px;text-decoration:none;border:1px solid transparent;cursor:pointer;font-family:inherit;line-height:1.2;text-transform:none;letter-spacing:0;box-shadow:none;text-align:center;background:none;color:#F4EFE7}
.ae .btn svg{flex-shrink:0}
.ae .btn-primary{background:#F8931F;color:#1A1208;border-color:#F8931F}.ae .btn-primary:hover{background:#FFA640;color:#1A1208}
.ae .btn-primary:disabled{background:#3A332D;border-color:#3A332D;color:#8F857A;cursor:default}
.ae .btn-ghost{background:transparent;color:#F4EFE7;border-color:#3A332D}.ae .btn-ghost:hover{color:#FFFFFF;border-color:#F4EFE7}
.ae .btn-danger{background:#C2412D;border-color:#C2412D;color:#FFF}.ae .btn-danger:hover{background:#D9533E}
.ae .btn-link{min-height:44px;padding:0 6px;color:#F8931F;border:0;background:none;text-decoration:underline;text-underline-offset:3px}
.ae .btn-link:hover{color:#FFA640}
.ae .btn.sm{min-height:40px;padding:0 14px;font-size:13px}.ae .btn-link.sm{min-height:36px;padding:0 4px}
.ae .btn.wide{width:100%}
.ae .btn:focus-visible,.ae button:focus-visible,.ae a:focus-visible,.ae input:focus-visible,.ae select:focus-visible,.ae textarea:focus-visible{outline:2px solid #F8931F;outline-offset:2px}
.ae-top{position:sticky;top:0;z-index:20;background:rgba(12,11,10,.94);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);border-bottom:1px solid #2B2622}
.admin-bar .ae-top{top:32px}
@media (max-width:782px){.admin-bar .ae-top{top:46px}}
@media (max-width:600px){.admin-bar .ae-top{top:0}}
.ae-top .in{max-width:1180px;margin:0 auto;padding:12px 20px;display:flex;align-items:center;justify-content:space-between;gap:16px}
.ae-top .bk{display:inline-flex;align-items:center;gap:8px;color:#B4A99A;font-size:13px;font-weight:600;min-height:44px}
.ae-top .bk:hover{color:#F4EFE7}
.ae-top img{height:34px;width:auto;display:block}
.ae-top .sp{width:120px;display:flex;justify-content:flex-end}
.ae-staff{max-width:1180px;margin:14px auto 0;padding:0 20px}
.ae-staff .in{padding:0 14px;border:1px dashed #6A5A3C;border-radius:6px;background:#1A1510;color:#E6DFD4;font-size:13px;line-height:1.5}
.ae-staff summary{cursor:pointer;min-height:40px;display:flex;align-items:center;gap:6px;color:#B4A99A}
.ae-staff p{margin:0 0 12px}
.ae-staff strong{color:#F8931F}
.ae-wrap{max-width:720px;margin:0 auto;padding:22px 20px 0}
.ae-wrap.wide{max-width:1180px}
#ae-app[data-view="home"],#ae-app[data-view="pick"],#ae-app[data-view="done"]{max-width:720px;margin:0 auto}
.ae .lead{font-size:16px;color:#B4A99A;margin-top:10px;max-width:56ch}.ae .lead.s{font-size:14px;margin:0 0 18px}
.ae .fine{font-size:12.5px;color:#8F857A;line-height:1.5;margin-top:14px}.ae .fine.c{text-align:center;display:block}
.ae .chip{display:inline-flex;align-items:center;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;padding:4px 8px;border-radius:3px;line-height:1.2;white-space:nowrap}
.ae .st-draft{background:transparent;color:#F8931F;box-shadow:inset 0 0 0 1px #F8931F}
.ae .st-ok{background:#1E3A28;color:#7FD69B}
.ae .st-info{background:#3D2E12;color:#F5B94A}
.ae .st-no{background:#3B1D18;color:#F08A78}
.ae .st-off{background:#2B2622;color:#8F857A}
.ae .tag-new{display:inline-block;font-size:10px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;padding:3px 6px;border-radius:3px;background:#F8931F;color:#1A1208;vertical-align:2px;margin-left:4px}
.ae .ae-card{background:#171412;border:1px solid #2B2622;border-radius:8px;padding:18px 20px;display:flex;flex-direction:column;gap:8px}
.ae .ae-card p{font-size:13.5px;color:#B4A99A;line-height:1.5}
.ae .g-t{font-size:16px;font-weight:700;color:#F4EFE7;line-height:1.3}
/* Who is entering */
.ae-who{display:flex;align-items:center;gap:10px;padding:14px 0;font-size:13px;color:#B4A99A;line-height:1.4}
.ae-who strong{color:#F4EFE7}
.ae-av{width:34px;height:34px;border-radius:50%;background:#2B2622;display:inline-flex;align-items:center;justify-content:center;font-weight:700;color:#F4EFE7;font-size:12px;flex-shrink:0}
.ae-note{margin:0 0 16px;padding:12px 14px;border-radius:6px;background:#171412;border:1px solid #2B2622;font-size:13.5px;line-height:1.5;color:#E6DFD4;display:flex;gap:10px;align-items:flex-start;flex-wrap:wrap}
.ae-note.warn{border-color:#8A5A1C;background:#1F1610;color:#F5D8A8}
/* Home */
.ae-h{padding:10px 0 4px}
.ae-h h1{font-size:54px;margin-top:8px}
.ae-list{list-style:none;margin:8px 0 18px;padding:0;display:flex;flex-direction:column;gap:10px}
.ae-item{display:grid;grid-template-columns:72px minmax(0,1fr);gap:14px;padding:14px;border:1px solid #2B2622;border-radius:8px;background:#171412;margin:0}
.ae-item .th{width:72px;height:72px;border-radius:6px;overflow:hidden;background:#211D19;display:flex;align-items:center;justify-content:center;color:#5C534A}
.ae-item .th img{width:100%;height:100%;object-fit:cover;display:block;margin:0;border:0;max-width:none}
.ae-item .m{min-width:0;display:flex;flex-direction:column;gap:5px}
.ae-item .top{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.ae-item .code{font-size:13px;letter-spacing:.04em;color:#F4EFE7}
.ae-item .nm{font-size:15px;font-weight:600;line-height:1.3;overflow-wrap:anywhere}.ae-item .nm em{color:#8F857A;font-weight:500}
.ae-item .meta{font-size:12px;color:#8F857A;line-height:1.4}
.ae-item .nt{font-size:12.5px;color:#F5D8A8;background:#1F1610;border-radius:4px;padding:6px 8px}
.ae-item .a{grid-column:1 / -1;display:flex;gap:8px;flex-wrap:wrap;align-items:center;justify-content:flex-end;border-top:1px solid #2B2622;padding-top:10px}
.ae-item .a .ae-ask{font-size:13px;color:#F5D8A8;margin-right:auto}
/* Step header and progress */
.ae-steph{display:flex;align-items:center;gap:12px;padding:8px 0 4px}
.ae-steph .t{display:flex;flex-direction:column;gap:4px;min-width:0;flex:1}
.ae-steph h1{font-size:34px}
.ae-round{display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;flex-shrink:0;border-radius:50%;border:1px solid #2B2622;background:none;color:#F4EFE7;cursor:pointer;padding:0;margin-left:-4px}
.ae-round:hover{border-color:#F4EFE7}.ae-round.sm{width:36px;height:36px;margin:0}
.ae-saved{display:block;font-size:12px;color:#8F857A;margin:-12px 0 16px;min-height:18px;text-align:right}
.ae-saved.ok:before{content:'';display:inline-block;width:7px;height:7px;border-radius:50%;background:#5BBF7A;margin-right:6px;vertical-align:1px}
.ae-saved.bad{color:#F08A78;text-align:left}
.ae-prog{list-style:none;display:flex;gap:6px;margin:14px 0 20px;padding:0}
.ae-prog li{flex:1;margin:0;padding:0;min-width:0}
.ae-prog button,.ae-prog .s{display:flex;flex-direction:column;align-items:flex-start;gap:6px;width:100%;padding:8px 0 0;border:0;border-top:3px solid #2B2622;background:none;color:#8F857A;font:inherit;font-size:11px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;cursor:pointer;text-align:left;line-height:1.2}
.ae-prog .s{cursor:default}
.ae-prog span span,.ae-prog button span{display:none}
.ae-prog li.done button,.ae-prog li.done .s{border-top-color:#7A5A2E;color:#B4A99A}
.ae-prog li.on .s,.ae-prog li.on button{border-top-color:#F8931F;color:#F4EFE7}
.ae-prog button:hover{color:#F4EFE7}
/* Layout with the side panel on computers */
.ae-cols{display:block}
.ae-side{display:flex;flex-direction:column;gap:14px;margin-top:28px}
.ae-guide ul{margin:4px 0 0;padding:0 0 0 18px}
.ae-guide li{font-size:13px;line-height:1.5;color:#D9D0C4;margin:0 0 6px}.ae-guide li::marker{color:#F8931F}
.ae-guide .not{padding:10px 12px;border-left:2px solid #F8931F;background:#1A1512;border-radius:0 4px 4px 0;font-size:13px}
.ae-guide .not strong{color:#F4EFE7}
.ae-guide a{font-size:13px;font-weight:600}
.ae-catline{display:flex;flex-direction:column;gap:4px;padding:14px 16px;border:1px solid #2B2622;border-radius:8px;background:#171412;margin:0 0 14px;position:relative}
.ae-catline strong{font-size:15px;line-height:1.3;padding-right:120px}
.ae-catline .btn-link{position:absolute;right:10px;top:50%;transform:translateY(-50%)}
/* Step 1 */
.ae-seg{display:flex;gap:4px;padding:4px;background:#171412;border:1px solid #2B2622;border-radius:8px;margin-top:4px}
.ae-seg .seg{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;flex:1;min-height:54px;border:0;background:transparent;color:#B4A99A;font:inherit;font-weight:600;font-size:13px;border-radius:6px;cursor:pointer;padding:6px 4px;line-height:1.2;text-align:center}
.ae-seg .seg small{font-size:10.5px;font-weight:500;color:#8F857A}
.ae-seg .seg.on{background:#2B2622;color:#F4EFE7}.ae-seg .seg.on small{color:#B4A99A}
.ae-pickwrap .hint{font-size:13px;color:#B4A99A;line-height:1.5;margin:14px 0 12px}
.ae-rows{display:flex;flex-direction:column;gap:8px}
.ae-row{display:flex;align-items:center;gap:12px;width:100%;min-height:60px;padding:12px 14px;border:1px solid #2B2622;border-radius:8px;background:#171412;color:#F4EFE7;text-align:left;font:inherit;cursor:pointer}
.ae-row:hover{border-color:#4A4038}
.ae-row.on{border-color:#F8931F;background:#1F1711;box-shadow:inset 0 0 0 1px #F8931F}
.ae-row.full{opacity:.5;cursor:not-allowed}
.ae-row .t{font-size:14.5px;font-weight:600;line-height:1.3;flex:1;min-width:0}
.ae-row .mm{font-size:11.5px;color:#B4A99A;white-space:nowrap}
.ae-more{margin-top:14px;border:1px solid #2B2622;border-radius:8px;padding:0 14px;background:#121010}
.ae-more summary{cursor:pointer;min-height:48px;display:flex;align-items:center;font-size:13.5px;font-weight:600;color:#F8931F}
.ae-more p{font-size:13.5px;color:#D9D0C4;line-height:1.55;margin:0 0 12px}.ae-more .not{color:#B4A99A}.ae-more .not strong{color:#F4EFE7}
/* Fields */
.ae-form{display:flex;flex-wrap:wrap;gap:16px 14px}
.ae-f{display:flex;flex-direction:column;gap:6px;width:100%;min-width:0}
.ae-f.half{width:calc(50% - 7px)}
.ae-f.hide{display:none}
.ae-f label,.ae-f .lab{font-size:13px;font-weight:600;color:#F4EFE7;line-height:1.35}
.ae-f .opt{font-weight:500;color:#8F857A;font-size:12px}
.ae-f .help{font-size:12px;color:#8F857A;line-height:1.45;order:2}
.ae-f input[type=text],.ae-f select,.ae-f textarea{order:1;width:100%;min-height:50px;padding:12px 14px;border:1px solid #3A332D;border-radius:6px;background:#171412;color:#F4EFE7;font:inherit;font-size:16px;line-height:1.4;-webkit-appearance:none;appearance:none;box-shadow:none;margin:0}
.ae-f textarea{min-height:120px;resize:vertical}
.ae-f select{background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%23B4A99A' stroke-width='2'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center;padding-right:38px}
.ae-f input::placeholder,.ae-f textarea::placeholder{color:#6B6158}
.ae-f input:focus,.ae-f select:focus,.ae-f textarea:focus{border-color:#F8931F;outline:none;box-shadow:0 0 0 1px #F8931F}
.ae-f input:disabled,.ae-f select:disabled,.ae-f textarea:disabled{opacity:.7}
.ae-f label,.ae-f .lab{order:0}
.ae-f .cnt{order:3;font-size:11.5px;color:#7D7368;align-self:flex-end}
.ae-f .ae-pair{order:1;display:flex;gap:8px}.ae-f .ae-pair select{flex:1}
.ae-f.miss input,.ae-f.miss select,.ae-f.miss textarea{border-color:#E8665A}
.ae-f.miss label,.ae-f.miss .lab{color:#F08A78}
.ae-yn{order:1;display:flex;gap:8px}
.ae-yn button{flex:1;min-height:50px;border:1px solid #3A332D;border-radius:6px;background:#171412;color:#F4EFE7;font:inherit;font-weight:600;font-size:15px;cursor:pointer}
.ae-yn button.on{border-color:#F8931F;background:#1F1711;box-shadow:inset 0 0 0 1px #F8931F}
.ae-check{position:relative;display:flex;gap:12px;align-items:flex-start;cursor:pointer;padding:12px 14px;border:1px solid #2B2622;border-radius:8px;background:#171412;font-size:13.5px;line-height:1.5;color:#E6DFD4}
.ae-check input{position:absolute;left:14px;top:12px;width:24px;height:24px;margin:0;opacity:0;cursor:pointer}
.ae-check .box{width:24px;height:24px;flex-shrink:0;border:1.5px solid #6B6158;border-radius:5px;display:inline-flex;align-items:center;justify-content:center;color:transparent;margin-top:-1px;background:#0C0B0A}
.ae-check .box svg{width:16px;height:16px}
.ae-check input:checked + .box{background:#F8931F;border-color:#F8931F;color:#1A1208}
.ae-check input:focus-visible + .box{outline:2px solid #F8931F;outline-offset:2px}
.ae-f.miss .ae-check{border-color:#E8665A}
/* Photos and files */
.ae-drop{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;min-height:150px;padding:20px;border:1.5px dashed #6A5A3C;border-radius:10px;background:#16120F;color:#F8931F;cursor:pointer;text-align:center;transition:border-color .2s,background-color .2s}
.ae-drop:hover,.ae-drop.over{border-color:#F8931F;background:#1F1711}
.ae-drop .t{font-size:16px;font-weight:700;color:#F4EFE7}
.ae-drop .s{font-size:12.5px;color:#8F857A;max-width:46ch;line-height:1.45}
.ae-drop input{position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer}
.ae-count{margin:16px 0 12px;font-size:13.5px;color:#B4A99A}.ae-count strong{font-family:'Barlow Condensed','Arial Narrow',sans-serif;font-size:30px;color:#F8931F;margin-right:4px;vertical-align:-3px}
.ae-count .up{color:#F8931F}
.ae-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.ae-ph{position:relative;margin:0;min-width:0;display:flex;flex-direction:column;gap:6px}
.ae-ph .im{display:block;aspect-ratio:4/3;border-radius:6px;overflow:hidden;background:#211D19}
.ae-ph .im img{width:100%;height:100%;object-fit:cover;display:block;margin:0;border:0;max-width:none}
.ae-ph figcaption{font-size:11px;color:#7D7368;line-height:1.3}
.ae-ph .cvb{position:absolute;left:6px;top:6px;display:inline-flex;align-items:center;height:24px;padding:0 8px;border-radius:12px;background:#F8931F;color:#1A1208;font-size:10.5px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}
.ae-ph .px{position:absolute;right:6px;top:6px;display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;padding:0;border:0;border-radius:50%;background:rgba(12,11,10,.8);color:#F4EFE7;cursor:pointer}
.ae-ph .px svg,.ae-ph .pr svg{width:16px;height:16px}
.ae-ph .pr{display:flex;align-items:center;gap:6px;min-height:34px}
.ae-ph .pr .mv{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;padding:0;border:1px solid #2B2622;border-radius:50%;background:none;color:#F4EFE7;cursor:pointer}
.ae-ph .pr .mv:disabled{opacity:.25;cursor:default}
.ae-ph .pr .sz{font-size:11px;color:#7D7368;margin-left:2px;white-space:nowrap}
.ae-ph .pr .mk{margin-left:auto;padding:0 2px;min-height:34px;border:0;background:none;color:#F8931F;font:inherit;font-size:12px;font-weight:600;cursor:pointer;text-decoration:underline;text-underline-offset:3px;white-space:nowrap}
.ae-ph.up .im{opacity:.55}
.ae-ph .bar,.ae-files .bar{display:block;height:4px;border-radius:2px;background:#2B2622;overflow:hidden}
.ae-ph .bar i,.ae-files .bar i{display:block;height:100%;width:0;background:#F8931F;transition:width .2s}
.ae-ph.err .im{opacity:.3}.ae-ph.err figcaption{color:#F08A78}
.ae-files{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px}
.ae-files li{display:flex;align-items:center;gap:10px;padding:10px 12px;border:1px solid #2B2622;border-radius:8px;background:#171412;margin:0;font-size:14px;min-width:0}
.ae-files li a,.ae-files li .nm{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#F4EFE7;font-weight:600}
.ae-files .ic{color:#F8931F;display:inline-flex}
.ae-files .kb{font-size:12px;color:#8F857A;white-space:nowrap}
.ae-files li .bar{width:80px}
.ae-files li.err{border-color:#8A3A2E}.ae-files li.err .kb{color:#F08A78;white-space:normal}
/* Step 4 */
.ae-sum{display:flex;gap:14px;align-items:center;padding:14px;border:1px solid #2B2622;border-radius:8px;background:#171412;margin-bottom:18px}
.ae-sum img{width:64px;height:64px;border-radius:6px;object-fit:cover;flex-shrink:0;margin:0;border:0}
.ae-sum div{display:flex;flex-direction:column;gap:4px;min-width:0}.ae-sum strong{font-size:15px;overflow-wrap:anywhere}.ae-sum span{font-size:12.5px;color:#B4A99A}
.ae-news{margin-top:20px;padding:16px;border:1px solid #F8931F;border-radius:8px;background:#1F1711;display:flex;flex-direction:column;gap:10px}
.ae-news .h{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.ae-news .tag-new{margin:0}
.ae-news p{font-size:13.5px;color:#E6DFD4;line-height:1.5}
.ae-news .ae-check{background:#171412}
.ae-decl{margin-top:22px;display:flex;flex-direction:column;gap:8px}
.ae-probs{margin-top:20px;padding:14px 16px;border:1px solid #8A3A2E;border-radius:8px;background:#1F1210;color:#F5C9C0;font-size:13.5px;line-height:1.5}
.ae-probs strong{color:#F08A78}.ae-probs ul{margin:8px 0 0;padding:0 0 0 18px}.ae-probs li{margin:0 0 4px}
.ae-ask-row{display:flex;gap:8px;align-items:center;flex-wrap:wrap;justify-content:center;font-size:13px;color:#F5D8A8;margin-top:6px}
/* The footer buttons stay in reach on phones */
.ae-foot{position:sticky;bottom:0;z-index:5;display:flex;flex-direction:column;gap:8px;margin-top:24px;padding:16px 0 calc(14px + env(safe-area-inset-bottom));background:linear-gradient(180deg,rgba(12,11,10,0) 0,#0C0B0A 22px)}
/* Done */
.ae-done{display:flex;flex-direction:column;gap:14px;padding-top:24px}
.ae-done h1{font-size:72px}
.ae-done .ae-code{display:flex;align-items:baseline;gap:12px}.ae-done .ae-code span{font-size:13px;color:#B4A99A;text-transform:uppercase;letter-spacing:.12em;font-weight:600}
.ae-done .ae-code{flex-wrap:wrap}.ae-done .ae-code strong{font-family:'Barlow Condensed','Arial Narrow',sans-serif;font-size:clamp(32px,9vw,46px);line-height:1;color:#F8931F;letter-spacing:.02em}
.ae-done .mail{font-size:13.5px;color:#B4A99A}
.ae-done h2{font-size:28px;margin-top:10px}
.ae-next{margin:0;padding:0 0 0 18px}.ae-next li{font-size:14px;line-height:1.55;color:#D9D0C4;margin:0 0 8px}.ae-next li::marker{color:#F8931F}
.ae-done-acts{display:flex;flex-direction:column;gap:10px;margin-top:10px}
/* Gates: login, membership, before opening */
.ae-gate{max-width:560px;margin:40px auto 0;padding:0 20px;display:flex;flex-direction:column;gap:16px}
.ae-gate h1{font-size:56px}
.ae-gate p{font-size:15px;color:#B4A99A;line-height:1.55}
.ae-gate .ae-card{gap:12px}
.ae-login form{display:flex;flex-direction:column;gap:12px;margin:0}
.ae-login form p{display:flex;flex-direction:column;gap:6px;margin:0}
.ae-login label{font-size:13px;font-weight:600;color:#F4EFE7}
.ae-login input[type=text],.ae-login input[type=password],.ae-login input[type=email]{width:100%;min-height:50px;padding:12px 14px;border:1px solid #3A332D;border-radius:6px;background:#0C0B0A;color:#F4EFE7;font:inherit;font-size:16px}
.ae-login .login-remember label{display:flex;gap:8px;align-items:center;font-weight:500;color:#B4A99A}
.ae-login input[type=submit]{min-height:52px;border:0;border-radius:6px;background:#F8931F;color:#1A1208;font:inherit;font-weight:700;font-size:15px;cursor:pointer;width:100%}
.ae-login input[type=submit]:hover{background:#FFA640}
.ae-gate .links{display:flex;gap:16px;flex-wrap:wrap;font-size:13.5px}
@media (min-width:960px){
	.ae-wrap.wide .ae-cols{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:48px;align-items:start}
	.ae-side{position:sticky;top:96px;margin-top:0}
	.ae-steph h1{font-size:44px}
	.ae-grid{grid-template-columns:repeat(3,minmax(0,1fr))}
	.ae-foot{position:static;background:none;flex-direction:row-reverse;justify-content:flex-start;align-items:center;flex-wrap:wrap}
	.ae-foot .btn.wide{width:auto;min-width:240px}
	.ae-foot .fine.c{text-align:left;flex-basis:100%;order:3}
	.ae-prog span span,.ae-prog button span{display:inline}
	.ae-prog button,.ae-prog .s{flex-direction:row;gap:8px;font-size:12px}
	.ae-prog button span,.ae-prog .s span{font-family:'Barlow Condensed','Arial Narrow',sans-serif;font-size:18px;color:inherit}
	.ae-item{grid-template-columns:88px minmax(0,1fr) auto;align-items:center}
	.ae-item .th{width:88px;height:88px}
	.ae-item .a{grid-column:auto;border-top:0;padding-top:0;flex-direction:column;align-items:stretch}
	.ae-done-acts{flex-direction:row;flex-wrap:wrap}.ae-done-acts .btn.wide{width:auto}
}
@media (max-width:560px){
	.ae-top .sp{width:auto}.ae-top .bk span{display:none}
	.ae-h h1{font-size:44px}.ae-steph h1{font-size:28px}.ae-done h1{font-size:60px}.ae-gate h1{font-size:44px}
	.ae-catline strong{padding-right:0}.ae-catline .btn-link{position:static;transform:none;align-self:flex-start;padding:0}
	.ae-f.half{width:100%}
	.ae-ph .pr .sz .kb{display:none}
}
@media (prefers-reduced-motion:reduce){.ae *{transition:none !important}}
</style>
<div class="ae" id="ae">
<header class="ae-top"><div class="in">
	<a class="bk" href="<?php echo esc_url( $awards ); ?>"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"></path><path d="M12 19l-7-7 7-7"></path></svg><span>Awards page</span></a>
	<a href="https://www.atfa.com.au/"><img src="<?php echo esc_url( $logo ); ?>" alt="ATFA Australasian Timber Flooring Association"></a>
	<span class="sp"><?php if ( is_user_logged_in() ) : ?><a class="bk" href="<?php echo esc_url( $mymem ); ?>"><span>My Membership</span></a><?php endif; ?></span>
</div></header>
<?php if ( 'app' === $view && $actor['test'] ) : ?>
<div class="ae-staff"><details class="in"><summary><strong>Staff test mode:</strong> your entries are tests</summary><p>Entries you make here are numbered TEST-&hellip;, emailed to you only and left out of the counts. <?php echo 'before' === $phase ? 'Members can enter from ' . esc_html( atfa_ae_when( 'open' ) ) . '.' : ( 'closed' === $phase ? 'Entries closed for members ' . esc_html( atfa_ae_when( 'close' ) ) . '.' : 'Entries are open to members.' ); ?> <?php if ( ! atfa_ae_is_public() ) : ?>This page is private until it is published.<?php endif; ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=atfa-entries' ) ); ?>">All entries in wp-admin</a></p></details></div>
<?php endif; ?>

<?php if ( 'login' === $view ) : ?>
<div class="ae-gate ae-login">
	<span class="eyebrow or">ATFA Flooring Awards 2027</span>
	<h1 class="disp">Log in to enter</h1>
	<p>Use your ATFA website login, the same one you use for My Membership. Any login at a current member business can enter, and your answers save as you go.</p>
	<div class="ae-card">
		<?php
		wp_login_form( array(
			'redirect'       => $here,
			'label_username' => 'Email or username',
			'label_log_in'   => 'Log in and enter',
			'id_form'        => 'ae-loginform',
			'id_username'    => 'ae-user',
			'id_password'    => 'ae-pass',
			'id_remember'    => 'ae-remember',
			'id_submit'      => 'ae-submit',
			'remember'       => true,
			'value_remember' => true,
		) );
		?>
	</div>
	<div class="links"><a href="<?php echo esc_url( wp_lostpassword_url( $here ) ); ?>">Forgotten your password?</a><a href="<?php echo esc_url( $mymem ); ?>">Log in with an email code on My Membership</a></div>
	<p class="fine">Not an ATFA member? The awards are open to current financial members. <a href="https://epoxy.atfa.com.au/registration">Join ATFA</a></p>
</div>
<?php elseif ( 'member' === $view || 'lapsed' === $view ) : ?>
<div class="ae-gate">
	<span class="eyebrow or">ATFA Flooring Awards 2027</span>
	<h1 class="disp"><?php echo 'lapsed' === $view ? 'Renew to enter' : 'Members only'; ?></h1>
	<?php if ( 'lapsed' === $view ) : ?>
	<p>The awards are open to current financial ATFA members, and the membership on this login isn't showing as current. Renew it on My Membership, then come back to enter.</p>
	<p>Renewed recently? It can take a day to come through. Call 1300 361 693 or email <a href="mailto:<?php echo esc_attr( $contact ); ?>"><?php echo esc_html( $contact ); ?></a> if it still says this.</p>
	<?php else : ?>
	<p>The awards are open to current financial ATFA members, and we can't find a current membership on this login (<?php echo esc_html( wp_get_current_user()->user_email ); ?>).</p>
	<p>If your business is a member, your login may not be linked to it yet. Call 1300 361 693 or email <a href="mailto:<?php echo esc_attr( $contact ); ?>"><?php echo esc_html( $contact ); ?></a> and we'll sort it out.</p>
	<?php endif; ?>
	<div class="links"><a class="btn btn-primary" href="<?php echo esc_url( $mymem ); ?>">Go to My Membership</a><a class="btn btn-ghost" href="<?php echo esc_url( $awards ); ?>">Back to the awards</a></div>
</div>
<?php elseif ( 'before' === $view ) : ?>
<div class="ae-gate">
	<span class="eyebrow or">ATFA Flooring Awards 2027</span>
	<h1 class="disp">Entries open soon</h1>
	<p>Entries open <?php echo esc_html( atfa_ae_when( 'open' ) ); ?> and close <?php echo esc_html( atfa_ae_when( 'close' ) ); ?>. Come back then: it takes about ten minutes, and photos go straight from your camera roll.</p>
	<div class="links"><a class="btn btn-primary" href="<?php echo esc_url( home_url( '/awards/' ) ); ?>">Get a reminder when entries open</a></div>
</div>
<?php else : ?>
<div class="ae-wrap wide">
	<main id="ae-app" data-boot="<?php echo esc_attr( wp_json_encode( $boot ) ); ?>" aria-live="off">
		<div class="ae-gate"><p>Loading the entry form&hellip;</p></div>
	</main>
	<noscript><div class="ae-gate"><p>The entry form needs JavaScript. Please turn it on, or call 1300 361 693 and we'll help you enter.</p></div></noscript>
</div>
<script src="<?php echo esc_url( ATFA_AWARDS_URL . 'assets/js/enter.js?v=' . ATFA_AWARDS_VERSION ); ?>"></script>
<?php endif; ?>
</div>
