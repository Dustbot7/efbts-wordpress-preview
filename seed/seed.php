<?php
/**
 * EFBTS v2 content seed. Run once on a fresh WordPress with the efbts theme and efbts-core plugin active:
 *   wp eval-file seed/seed.php            (or require it after wp-load.php)
 * It is safe to run again: existing pages/items with the same slug are updated, media is not duplicated.
 *
 * Content comes from the live prototype (efbts-edmonton.netlify.app) with the changes in the v2 brief.
 * Vote participants are NOT seeded (the ballot starts empty).
 */
if ( ! defined( 'ABSPATH' ) ) { exit( "Load WordPress first.\n" ); }

if ( ! defined( 'EFBTS_SEED_DIR' ) ) define( 'EFBTS_SEED_DIR', __DIR__ );
$EFBTS_SEED = EFBTS_SEED_DIR;
define( 'EFBTS_SEED_VIDEO_FALLBACK', 'https://cdn.jsdelivr.net/gh/Dustbot7/efbts-wordpress-preview@main/seed/media/videos/camp-2026.mp4' );

function efbts_seed_log( $m ) { if ( defined( 'WP_CLI' ) && WP_CLI ) { WP_CLI::log( $m ); } else { error_log( '[efbts-seed] ' . $m ); } }

/* ---------- 1. Settings ---------- */
update_option( 'blogname', 'Edmonton Firefighters Burn Treatment Society' );
update_option( 'blogdescription', 'Burn care, funded by the generous donations.' );
update_option( 'timezone_string', 'America/Edmonton' );
update_option( 'date_format', 'F j, Y' );
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'default_comment_status', 'closed' );
update_option( 'default_ping_status', 'closed' );
update_option( 'thumbnail_size_w', 0 ); update_option( 'thumbnail_size_h', 0 );
if ( function_exists( 'efbts_core_install' ) ) efbts_core_install();

foreach ( array( 'hello-world' => 'post', 'sample-page' => 'page', 'privacy-policy' => 'page' ) as $slug => $type ) {
	$p = get_page_by_path( $slug, OBJECT, $type );
	if ( $p ) wp_delete_post( $p->ID, true );
}
foreach ( get_comments( array( 'number' => 50 ) ) as $c ) wp_delete_comment( $c->comment_ID, true );

/* ---------- 2. Media (no extra sizes: the theme always shows the original) ---------- */
function efbts_seed_media( $rel ) {
	$map = get_option( 'efbts_seed_media', array() );
	if ( isset( $map[ $rel ] ) && get_post( $map[ $rel ] ) ) return (int) $map[ $rel ];
	$src = EFBTS_SEED_DIR . '/media/' . $rel;
	if ( ! file_exists( $src ) ) return 0;
	$up   = wp_upload_dir( '2026/12' );
	$name = wp_unique_filename( $up['path'], basename( $rel ) );
	$dest = $up['path'] . '/' . $name;
	if ( ! @copy( $src, $dest ) ) return 0;
	$type = wp_check_filetype( $name, array_merge( wp_get_mime_types(), array( 'svg' => 'image/svg+xml' ) ) );
	$id = wp_insert_attachment( array(
		'post_mime_type' => $type['type'] ? $type['type'] : 'application/octet-stream',
		'post_title'     => ucwords( str_replace( array( '-', '_' ), ' ', pathinfo( $name, PATHINFO_FILENAME ) ) ),
		'post_status'    => 'inherit',
	), $dest );
	if ( is_wp_error( $id ) || ! $id ) return 0;
	$meta = array( 'file' => _wp_relative_upload_path( $dest ), 'sizes' => array(), 'filesize' => filesize( $dest ) );
	if ( 0 === strpos( (string) $type['type'], 'image/' ) && 'image/svg+xml' !== $type['type'] ) {
		$sz = @getimagesize( $dest );
		if ( $sz ) { $meta['width'] = $sz[0]; $meta['height'] = $sz[1]; }
	}
	wp_update_attachment_metadata( $id, $meta );
	$map[ $rel ] = $id;
	update_option( 'efbts_seed_media', $map, false );
	return (int) $id;
}
function efbts_seed_alt( $id, $alt ) {
	if ( $id && $alt ) update_post_meta( $id, '_wp_attachment_image_alt', $alt );
}

/* ---------- 3. Content placeholders ---------- */
function efbts_seed_expand( $html ) {
	// Alt text from the markup goes onto the attachment too, so editors see it in the media library.
	if ( preg_match_all( '/<img src="\{\{url:([^}]+)\}\}" alt="([^"]*)"/', $html, $mm, PREG_SET_ORDER ) ) {
		foreach ( $mm as $m ) { $id = efbts_seed_media( $m[1] ); if ( $id && ! get_post_meta( $id, '_wp_attachment_image_alt', true ) ) efbts_seed_alt( $id, html_entity_decode( $m[2], ENT_QUOTES ) ); }
	}
	$html = preg_replace_callback( '/\{\{(url|id):([^}]+)\}\}/', function ( $m ) {
		$id = efbts_seed_media( $m[2] );
		if ( 'id' === $m[1] ) return $id ? (string) $id : '0';
		if ( $id ) return wp_get_attachment_url( $id );
		return 0 === strpos( $m[2], 'videos/' ) ? EFBTS_SEED_VIDEO_FALLBACK : '';
	}, $html );
	return str_replace( array( '{"id":0,', '"id":0,', ',"id":0' ), array( '{', '', '' ), $html );
}

function efbts_seed_post( $args, $meta = array(), $thumb = '' ) {
	$existing = get_page_by_path( $args['post_name'], OBJECT, $args['post_type'] );
	$args = array_merge( array( 'post_status' => 'publish', 'comment_status' => 'closed', 'ping_status' => 'closed' ), $args );
	if ( $existing ) $args['ID'] = $existing->ID;
	$id = $existing ? wp_update_post( wp_slash( $args ), true ) : wp_insert_post( wp_slash( $args ), true );
	if ( is_wp_error( $id ) ) { efbts_seed_log( 'Failed: ' . $args['post_name'] . ' ' . $id->get_error_message() ); return 0; }
	foreach ( $meta as $k => $v ) update_post_meta( $id, '_efbts_' . $k, $v );
	if ( $thumb ) { $t = efbts_seed_media( $thumb ); if ( $t ) set_post_thumbnail( $id, $t ); }
	return $id;
}

/* ---------- 4. Pages ---------- */
$pages = array(
	'home'        => 'Home',
	'about'       => 'About',
	'events'      => 'Events',
	'camp'        => 'Camp',
	'calendar'    => 'Calendar',
	'support'     => 'Support',
	'survivors'   => 'Survivors',
	'burn-week'   => 'Burn Week',
	'contact'     => 'Contact',
	'news'        => 'News',
	'donate'      => 'Donate',
	'privacy'     => 'Privacy Statement',
	'terms'       => 'Terms of Use',
	'vote'        => 'Vote',
	'team-office' => 'Team office',
);
$page_ids = array();
$order = 0;
foreach ( $pages as $slug => $title ) {
	$file = $EFBTS_SEED . '/content/' . $slug . '.html';
	$content = file_exists( $file ) ? efbts_seed_expand( file_get_contents( $file ) ) : '';
	$page_ids[ $slug ] = efbts_seed_post( array( 'post_type' => 'page', 'post_name' => $slug, 'post_title' => $title, 'post_content' => $content, 'menu_order' => $order++ ) );
}
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $page_ids['home'] );
update_option( 'wp_page_for_privacy_policy', $page_ids['privacy'] );
efbts_seed_log( 'Pages: ' . count( $page_ids ) );

/* ---------- 5. Events (from the prototype's Events page) ---------- */
$events = array(
	array( 'gala', 'Turn Up the Heat Gala', 1, array(
		'date' => '2027-04-24', 'kind' => 'Upcoming', 'venue' => 'Fantasyland Hotel, West Edmonton Mall',
		'summary' => 'An evening with Edmonton firefighters, burn survivors, and their families. Tables of ten, a plated dinner, and entertainment from the calendar crew.',
		'details' => "Cocktail hour 5:00–6:00 p.m., dinner at 6:30 p.m.\nLive entertainment from the 2027 Turn Up the Heat calendar participants.\nRaffle and 50/50. Tickets are scheduled to go on sale February 1, 2027.\nProceeds support burn camp, treatment, research, and recovery.",
		'btn1_label' => 'VOTE', 'btn1_url' => '/vote/', 'btn1_style' => 'navy',
		'btn2_label' => 'Tickets', 'btn2_url' => 'https://www.zeffy.com/en-CA/ticketing/efbts-gala', 'btn2_style' => 'ember',
		'btn3_label' => 'gala@efbts.ca', 'btn3_url' => 'gala@efbts.ca', 'btn3_style' => 'line',
		'anchor' => 'gala', 'on_home' => '1', 'fit' => 'contain',
	), 'photos/pages/gala-2027.jpg', '2027 Turn Up the Heat Gala, April 24' ),
	array( 'golf', 'Edmonton Firefighters Golf Classic', 2, array(
		'date' => '2027-06-18', 'kind' => 'Upcoming', 'venue' => 'Red Tail Landing Golf and Country Club',
		'summary' => 'A Texas scramble at Red Tail Landing, near the airport, with auctions after the round. Teams of four.',
		'details' => "Noon registration. Shotgun start at 1:00 p.m. Four-person Texas scramble.\nRegistration is $900 for a team of four.\nIncludes 18 holes and a power cart, contests, breakfast, and a prime-rib lunch buffet. Food and drink are supplied through the round.\nBuffet dinner, entertainment, and live and silent auctions follow play.\nSponsorships are open. The course is at 435 Airport Perimeter Rd #7, Edmonton International Airport.",
		'btn1_label' => 'scott.elkow@efbts.ca', 'btn1_url' => 'scott.elkow@efbts.ca', 'btn1_style' => 'line',
		'anchor' => 'golf', 'on_home' => '1', 'fit' => 'contain',
	), 'photos/pages/golf-2027.jpg', '2027 Edmonton Firefighters Golf Classic, June 18' ),
	array( 'calendar', 'Turn Up the Heat Calendar', 3, array(
		'when' => 'On sale through the year', 'kind' => 'Ongoing', 'venue' => 'Pickup, in person, or shipped',
		'summary' => 'The calendar is one of the society’s steadiest fundraisers. Every copy supports care on the unit and camp for children.',
		'details' => "Orders of five or more: email calendar@efbts.ca for a shipping discount.\nShipping is available on smaller orders for a fee.\nSay on the order form whether you will pick up, or bought in person.",
		'btn1_label' => 'Order', 'btn1_url' => 'https://www.zeffy.com/en-CA/ticketing/2027-turn-up-the-heat-calendar', 'btn1_style' => 'ember',
		'btn2_label' => 'calendar@efbts.ca', 'btn2_url' => 'calendar@efbts.ca', 'btn2_style' => 'line',
		'anchor' => 'calendar', 'fit' => 'contain',
	), 'photos/pages/calendar-cover.png', '2026 Turn Up the Heat calendar' ),
	array( 'truck-pull', 'Center High Truck Pull', 4, array(
		'when' => 'Seasonal school fundraiser', 'kind' => 'Community', 'venue' => 'With Centre High students',
		'summary' => 'Student teams compete to pull a fire truck. It is loud, a little ridiculous, and it raises money for burn care.',
		'details' => "The pull is a partnership with students, not a ticketed gala.\nSupporters can give to the truck-pull campaign even if they are not on a team.",
		'btn1_label' => 'Give to the truck pull', 'btn1_url' => 'https://www.zeffy.com/en-CA/peer-to-peer/efbts-truck-pull', 'btn1_style' => 'ember',
		'anchor' => 'pull', 'fit' => 'contain',
	), 'photos/pages/truck-pull.png', 'Centre High students pulling an Edmonton fire engine' ),
);
foreach ( $events as $e ) {
	$id = efbts_seed_post( array( 'post_type' => 'efbts_event', 'post_name' => $e[0], 'post_title' => $e[1], 'menu_order' => $e[2] ), $e[3], $e[4] );
	efbts_seed_alt( get_post_thumbnail_id( $id ), $e[5] );
}

/* ---------- 6. Sponsors (prototype order, names and links) ---------- */
$sponsors = array(
	array( 'uhf.png', 'University Hospital Foundation', 'https://www.universityhospitalfoundation.ab.ca/' ),
	array( 'easter.png', 'Easter Seals', 'https://easterseals.ab.ca/camp-horizon/' ),
	array( 'vvfd.png', 'Valleyview Fire Department', '' ),
	array( 'ececaf.png', 'ECECAF', 'https://ececaf.ca/' ),
	array( 'centre.png', 'Centre High', '' ),
	array( 'shell.png', 'Shell Scotford', 'https://www.shell.ca/en_ca/about-us/projects-and-sites/scotford.html' ),
	array( 'oilcity.png', 'Oil City Mechanical', '' ),
	array( 'syc.png', 'SYC Brewing Co.', '' ),
	array( 'petsmart.png', 'PetSmart Charities', '' ),
	array( 'retirees.png', 'Edmonton Fire Department Retirees', 'https://www.edmontonfirefighters.com/Retirees' ),
	array( 'wolfe.jpeg', 'Wolfe Pack Warriors', 'https://www.wolfepackwarriors.com/' ),
	array( 'dd.png', 'Double Diamond Electronics', 'https://doublediamondltd.com/' ),
	array( 'angus-watt.png', 'Angus Watt Advisory Group', '' ),
	array( 'jiffy-lube.jpg', 'Jiffy Lube Leduc', '' ),
	array( 'mortgage-connection.png', 'Mortgage Connection', '' ),
	array( 'iaff-209.png', 'Edmonton Fire Fighters Union Local 209', '' ),
	array( 'gs-construction.png', 'GS Construction', '' ),
	array( 'cooperators.png', 'Co-operators', 'https://www.cooperators.ca/' ),
	array( 'belairdirect.png', 'belairdirect', 'https://www.belairdirect.com/' ),
	array( 'thescore-bet.jpg', 'theScore Bet', 'https://www.thescore.bet/' ),
	array( 'lucere.png', 'Lucere', '' ),
	array( 'buco.jpg', 'Buco Pizzeria + Vino', 'https://www.bucopizzeria.com/' ),
);
foreach ( $sponsors as $i => $s ) {
	$id = efbts_seed_post( array( 'post_type' => 'efbts_sponsor', 'post_name' => sanitize_title( pathinfo( $s[0], PATHINFO_FILENAME ) ), 'post_title' => $s[1], 'menu_order' => $i + 1 ), $s[2] ? array( 'url' => $s[2] ) : array(), 'photos/sponsors/' . $s[0] );
	if ( ! $s[2] ) delete_post_meta( $id, '_efbts_url' );
	efbts_seed_alt( get_post_thumbnail_id( $id ), $s[1] );
}

/* ---------- 7. Milestones ---------- */
$milestones = array(
	array( '1977', 'Founded by a small group of firefighters that saw a need for a burn unit in Edmonton.' ),
	array( '1977–1983', 'Magic Show. Final total raised $2,975,000.00.' ),
	array( '1982', 'An 11-bed unit opens at the University of Alberta Hospital. Dedicated name: Firefighters Burn Treatment Unit.' ),
	array( '1984', 'Valleyview Fire Department begins a support that is still going, including a $40,000 gift marking 40 years.' ),
	array( '1987', 'Hosted the first Alberta Burn Camp.' ),
	array( '2008', 'Alberta Firefighters\' Burn Camp found a new home at Easter Seals Camp Horizon.' ),
	array( '2009', 'Became a member of the International Association of Burn Camps.' ),
	array( '2010', 'Recipients of the John A. Moncrief Award, American Burn Foundation.' ),
	array( '2012', 'Expanded the society with the appointment of Strathcona County Firefighters.' ),
	array( '2013', 'Four active members honoured with the Queen\'s Diamond Jubilee Medal.' ),
	array( '2024', 'Donors and sponsors fund a $100,000 Laser Doppler Imaging scanner for the unit.' ),
);
foreach ( $milestones as $i => $m ) {
	efbts_seed_post( array( 'post_type' => 'efbts_milestone', 'post_name' => 'milestone-' . sanitize_title( $m[0] ), 'post_title' => $m[0], 'menu_order' => $i + 1 ), array( 'text' => $m[1] ) );
}

/* ---------- 8. News (prototype summaries; bodies from facts on efbts.ca and the prototype) ---------- */
$topics = array();
foreach ( array( 'Care', 'Events', 'Community' ) as $t ) {
	$term = term_exists( $t, 'efbts_news_topic' );
	if ( ! $term ) $term = wp_insert_term( $t, 'efbts_news_topic' );
	$topics[ $t ] = is_array( $term ) ? (int) $term['term_id'] : (int) $term;
}
function efbts_p( $t ) { return "<!-- wp:paragraph -->\n<p>" . $t . "</p>\n<!-- /wp:paragraph -->\n\n"; }
function efbts_more( $label, $url ) { return "<!-- wp:buttons {\"className\":\"mt-6\"} -->\n<div class=\"wp-block-buttons mt-6\"><!-- wp:button {\"className\":\"is-style-navy\"} -->\n<div class=\"wp-block-button is-style-navy\"><a class=\"wp-block-button__link wp-element-button\" href=\"" . $url . "\">" . $label . "</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->\n"; }
$news = array(
	array( '2027-gala-date', 'The 2027 Turn Up the Heat Gala is set for April 24', 'Events', 'November 2026', '2026-11-02 09:00:00',
		'Fantasyland Hotel hosts the next gala. Tickets are planned to open February 1, 2027, with tables of ten.',
		efbts_p( 'The 2027 Turn Up the Heat Gala is on Saturday, April 24, 2027, at the Fantasyland Hotel in West Edmonton Mall.' )
		. efbts_p( 'Cocktail hour runs from 5:00 to 6:00 p.m., with dinner at 6:30 p.m. Tables are for ten, and the evening includes live entertainment from the 2027 Turn Up the Heat calendar participants, a raffle and a 50/50.' )
		. efbts_p( 'Tickets are scheduled to go on sale February 1, 2027. Proceeds support burn camp, treatment, research, and recovery. Questions go to <a href="mailto:gala@efbts.ca">gala@efbts.ca</a>.' )
		. efbts_more( 'Gala details', '/events/#gala' ),
		'photos/pages/gala-2027.jpg', 'contain', '2027 Turn Up the Heat Gala poster' ),
	array( 'calendar-fundraiser', 'The Turn Up the Heat calendar, and where the money goes', 'Events', '2026 season', '2026-01-15 09:00:00',
		'Calendars remain the most everyday way to support the unit, the camp, and equipment like the LDI scanner.',
		efbts_p( 'The Turn Up the Heat calendar is one of the society’s steadiest fundraisers. Every copy supports care on the Firefighters Burn Treatment Unit and camp for children.' )
		. efbts_p( 'Calendars can be picked up, bought in person, or shipped. Orders of five or more can email <a href="mailto:calendar@efbts.ca">calendar@efbts.ca</a> for a shipping discount; smaller orders can be shipped for a fee.' )
		. efbts_more( 'Order the calendar', '/calendar/' ),
		'photos/pages/calendar-cover.png', 'contain', '2026 Turn Up the Heat calendar' ),
	array( 'ldi-scanner-in-use', 'The new LDI scanner is at work on the burn unit', 'Care', 'November 2025', '2025-11-03 09:00:00',
		'Society members visited the University of Alberta Hospital to see the Laser Doppler Imaging scanner their donors paid for.',
		efbts_p( 'Society members visited the University of Alberta Hospital to see the Laser Doppler Imaging (LDI) scanner their donors paid for.' )
		. efbts_p( 'An LDI machine helps support the clinical diagnosis of the depth of a burn injury. It reads the blood flow in a burn wound and helps the team judge whether a burn is likely to heal on its own or needs surgery.' )
		. efbts_more( 'What donations buy', '/support/' ),
		'', '', '' ),
	array( 'valleyview-forty-years', 'Valleyview Fire Department marks four decades beside EFBTS', 'Community', '2024', '2024-09-03 09:00:00',
		'A department that has supported the society since 1984 marked the anniversary with a $40,000 gift.',
		efbts_p( 'Valleyview Fire Department has supported the Edmonton Firefighters Burn Treatment Society since 1984.' )
		. efbts_p( 'To mark 40 years of that support, the department made a $40,000 gift to the society. Thank you, Valleyview.' )
		. efbts_more( 'Our sponsors', '/about/' ),
		'photos/real/pumpers.jpg', 'cover', 'Edmonton Fire Rescue pumpers at a society event' ),
	array( 'ldi-goal-reached', '2024: the $100,000 scanner goal is met', 'Care', '2024', '2024-03-04 09:00:00',
		'Fundraising and sponsors closed the campaign for a new Laser Doppler Imaging machine on the burn unit.',
		efbts_p( 'Through hard work fundraising and many great sponsors, the society reached its goal of raising $100,000 for a new Laser Doppler Imaging (LDI) machine for the Edmonton Firefighters Burn Treatment Unit at the University of Alberta Hospital.' )
		. efbts_p( 'The LDI helps diagnose the blood flow in a burn wound and the likelihood of a burn healing on its own, or the need for surgical intervention.' )
		. efbts_p( 'Thank you to everyone who supported and helped reach the goal.' )
		. efbts_more( 'What donations buy', '/support/' ),
		'', '', '' ),
);
foreach ( $news as $n ) {
	$id = efbts_seed_post( array( 'post_type' => 'efbts_news', 'post_name' => $n[0], 'post_title' => $n[1], 'post_date' => $n[4], 'post_excerpt' => $n[5], 'post_content' => $n[6] ), array_filter( array( 'date_label' => $n[3], 'fit' => $n[8] ) ), $n[7] );
	wp_set_object_terms( $id, array( $topics[ $n[2] ] ), 'efbts_news_topic' );
	if ( $n[7] ) efbts_seed_alt( get_post_thumbnail_id( $id ), $n[9] );
}

/* ---------- 9. Menus ---------- */
function efbts_seed_menu( $name, $location, $items ) {
	$menu = wp_get_nav_menu_object( $name );
	$mid  = $menu ? $menu->term_id : wp_create_nav_menu( $name );
	foreach ( (array) wp_get_nav_menu_items( $mid ) as $old ) wp_delete_post( $old->ID, true );
	foreach ( $items as $i => $it ) {
		$args = array( 'menu-item-title' => $it[0], 'menu-item-status' => 'publish', 'menu-item-position' => $i + 1 );
		if ( is_int( $it[1] ) ) { $args['menu-item-type'] = 'post_type'; $args['menu-item-object'] = 'page'; $args['menu-item-object-id'] = $it[1]; }
		else { $args['menu-item-type'] = 'custom'; $args['menu-item-url'] = $it[1]; }
		wp_update_nav_menu_item( $mid, 0, $args );
	}
	$locs = get_theme_mod( 'nav_menu_locations', array() );
	$locs[ $location ] = $mid;
	set_theme_mod( 'nav_menu_locations', $locs );
}
efbts_seed_menu( 'Main menu', 'primary', array(
	array( 'Events', $page_ids['events'] ), array( 'Camp', $page_ids['camp'] ), array( 'Calendar', $page_ids['calendar'] ),
	array( 'Support', $page_ids['support'] ), array( 'Survivors', $page_ids['survivors'] ), array( 'Burn Week', $page_ids['burn-week'] ),
	array( 'Contact', $page_ids['contact'] ),
) );
efbts_seed_menu( 'Footer links', 'footer', array(
	array( 'Facebook', 'https://www.facebook.com/burntreatment' ), array( 'Instagram', 'https://www.instagram.com/efbts.ca/' ),
	array( 'Team office', $page_ids['team-office'] ), array( 'Privacy Statement', $page_ids['privacy'] ), array( 'Terms of Use', $page_ids['terms'] ),
) );

flush_rewrite_rules( false );
efbts_seed_log( 'EFBTS v2 seed complete.' );
