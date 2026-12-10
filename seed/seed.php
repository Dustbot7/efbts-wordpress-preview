<?php
/**
 * EFBTS content seeder. Run once on a fresh WordPress with the efbts theme and
 * efbts-core plugin installed:
 *     wp eval-file seed/seed.php
 * or (Playground) require it after wp-load.php. Safe to re-run: it skips items
 * that already exist (matched by slug / internal key).
 */
if ( ! defined( 'ABSPATH' ) ) { exit( "Load WordPress first.\n" ); }

$EFBTS_SEED = __DIR__;
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

function efbts_seed_log( $m ) { if ( defined( 'WP_CLI' ) && WP_CLI ) { WP_CLI::log( $m ); } else { error_log( '[efbts-seed] ' . $m ); } }

/* ---------- 1. Theme, plugin, settings ---------- */
if ( get_stylesheet() !== 'efbts' ) { switch_theme( 'efbts' ); }
if ( ! function_exists( 'efbts_register_post_types' ) ) {
	activate_plugin( 'efbts-core/efbts-core.php' );
	require_once WP_PLUGIN_DIR . '/efbts-core/efbts-core.php';
}
efbts_register_post_types();
efbts_grant_caps();
efbts_ballot_install_tables();
if ( function_exists( 'efbts_members_install' ) ) { efbts_members_install(); }

update_option( 'blogname', 'Edmonton Firefighters Burn Treatment Society' );
update_option( 'blogdescription', 'Volunteer firefighters supporting burn treatment, research and recovery since 1977' );
update_option( 'timezone_string', 'America/Edmonton' );
update_option( 'date_format', 'F j, Y' );
update_option( 'time_format', 'g:i a' );
update_option( 'start_of_week', 0 );
update_option( 'default_comment_status', 'closed' );
update_option( 'default_ping_status', 'closed' );
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'efbts_contact_to', 'info@efbts.ca' );

/* Remove the WordPress sample content. */
foreach ( array( 'hello-world' => 'post', 'sample-page' => 'page', 'privacy-policy' => 'page' ) as $slug => $type ) {
	$p = get_page_by_path( $slug, OBJECT, $type );
	if ( $p && 'efbts' !== get_post_meta( $p->ID, '_efbts_seed', true ) ) { wp_delete_post( $p->ID, true ); }
}
update_option( 'wp_page_for_privacy_policy', 0 );

/* ---------- 2. Media from efbts.ca ---------- */
$media_meta = array(
	'efbts-crest' => 'Edmonton Firefighters Burn Treatment Society crest',
	'afbc-logo' => "Alberta Fire Fighters' Burn Camp for Children logo",
	'burn-awareness-week-logo' => 'Alberta Burn Awareness Week logo',
	'edmonton-pumpers' => 'Edmonton fire pumper truck in front of the downtown skyline',
	'ldi-scanner' => 'moorLDI laser Doppler imaging scanner',
	'ldi-fundraising-thermometer' => 'LDI machine fundraising thermometer: $100,000 goal reached',
	'turn-up-the-heat-gala-poster' => 'Turn Up The Heat Gala poster',
	'golf-classic-poster' => 'Edmonton Firefighters Golf Classic poster',
	'turn-up-the-heat-calendar' => 'Turn Up The Heat Calendar firefighters',
	'fire-engine-abcs-book' => "Fire Engine ABC's for Junior Fire Fighters children's book",
);
$media = array();
$efbts_files = array_filter( (array) scandir( $EFBTS_SEED . '/media' ), function ( $f ) { return (bool) preg_match( '/\.(png|jpe?g)$/i', $f ); } );
sort( $efbts_files );
foreach ( array_map( function ( $f ) use ( $EFBTS_SEED ) { return $EFBTS_SEED . '/media/' . $f; }, $efbts_files ) as $file ) {
	$key = pathinfo( $file, PATHINFO_FILENAME );
	$existing = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_efbts_key', 'meta_value' => $key, 'fields' => 'ids', 'posts_per_page' => 1 ) );
	if ( $existing ) { $media[ $key ] = (int) $existing[0]; continue; }
	$tmp = wp_tempnam( basename( $file ) );
	copy( $file, $tmp );
	$title = isset( $media_meta[ $key ] ) ? $media_meta[ $key ] : ucwords( str_replace( array( 'sponsor-', '-' ), array( '', ' ' ), $key ) );
	$id = media_handle_sideload( array( 'name' => basename( $file ), 'tmp_name' => $tmp ), 0, $title );
	if ( is_wp_error( $id ) ) { efbts_seed_log( 'Media failed: ' . $key . ' ' . $id->get_error_message() ); @unlink( $tmp ); continue; }
	update_post_meta( $id, '_efbts_key', $key );
	update_post_meta( $id, '_wp_attachment_image_alt', $title );
	wp_update_post( array( 'ID' => $id, 'post_content' => 'Source: efbts.ca public media' ) );
	$media[ $key ] = (int) $id;
}
efbts_seed_log( 'Media: ' . count( $media ) );

if ( isset( $media['efbts-crest'] ) ) {
	update_option( 'site_logo', $media['efbts-crest'] );
	update_option( 'site_icon', $media['efbts-crest'] );
}

/* ---------- 3. Content expansion helpers ---------- */
function efbts_seed_expand( $html, $media, $cta_id ) {
	$html = preg_replace_callback( '/\{\{image:([a-z0-9\-]+)\|([^|]*)\|([a-z_]+)\|([^}]*)\}\}/', function ( $m ) use ( $media ) {
		$key = $m[1]; $alt = $m[2]; $size = $m[3]; $cls = trim( $m[4] );
		if ( empty( $media[ $key ] ) ) { return ''; }
		$id  = $media[ $key ];
		$url = wp_get_attachment_image_url( $id, $size );
		$attrs = array( 'id' => $id, 'sizeSlug' => $size, 'linkDestination' => 'none' );
		if ( $cls ) { $attrs['className'] = $cls; }
		return '<!-- wp:image ' . wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES ) . " -->\n"
			. '<figure class="wp-block-image size-' . $size . ( $cls ? ' ' . $cls : '' ) . '"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" class="wp-image-' . $id . '"/></figure>' . "\n<!-- /wp:image -->";
	}, $html );
	$html = preg_replace_callback( '/\{\{(url|id):([a-z0-9\-]+)\}\}/', function ( $m ) use ( $media ) {
		if ( empty( $media[ $m[2] ] ) ) { return 'url' === $m[1] ? '' : '0'; }
		return 'url' === $m[1] ? wp_get_attachment_image_url( $media[ $m[2] ], 'full' ) : (string) $media[ $m[2] ];
	}, $html );
	$html = str_replace( '{{cta}}', '<!-- wp:block {"ref":' . (int) $cta_id . '} /-->', $html );
	return $html;
}

function efbts_seed_post( $args, $meta = array() ) {
	$args = wp_parse_args( $args, array( 'post_status' => 'publish', 'post_author' => 1, 'comment_status' => 'closed', 'ping_status' => 'closed' ) );
	// Exact match on type + slug (get_page_by_path would also match attachments).
	$existing = get_posts( array( 'post_type' => $args['post_type'], 'name' => $args['post_name'], 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids' ) );
	if ( $existing ) { return (int) $existing[0]; }
	$id = wp_insert_post( wp_slash( $args ), true );
	if ( is_wp_error( $id ) ) { efbts_seed_log( 'Insert failed: ' . $args['post_name'] . ' ' . $id->get_error_message() ); return 0; }
	update_post_meta( $id, '_efbts_seed', 'efbts' );
	foreach ( $meta as $k => $v ) {
		if ( '_thumbnail_id' === $k ) { if ( $v ) { set_post_thumbnail( $id, $v ); } continue; }
		if ( '' !== $v && null !== $v ) { update_post_meta( $id, $k, $v ); }
	}
	return (int) $id;
}

/* ---------- 4. Synced "Donate call to action" pattern ---------- */
$cta_id = efbts_seed_post( array(
	'post_type'    => 'wp_block',
	'post_name'    => 'donate-call-to-action',
	'post_title'   => 'Donate call to action',
	'post_content' => file_get_contents( $EFBTS_SEED . '/content/cta.html' ),
) );

/* ---------- 5. Pages ---------- */
$pages = array(
	'home'      => array( 'Home', 'home.html', 0 ),
	'about'     => array( 'About', 'about.html', 1 ),
	'events'    => array( 'Events', 'events.html', 2 ),
	'camp'      => array( 'Camp', 'camp.html', 3 ),
	'survivors' => array( 'Survivors', 'survivors.html', 4 ),
	'burn-week' => array( 'Burn Week', 'burn-week.html', 5 ),
	'news'      => array( 'News', '', 6 ),
	'donate'    => array( 'Donate', 'donate.html', 7 ),
	'contact'   => array( 'Contact', 'contact.html', 8 ),
	'privacy'   => array( 'Privacy', 'privacy.html', 9 ),
	'terms'     => array( 'Terms', 'terms.html', 10 ),
	'members'   => array( 'Members', 'members.html', 11 ),
);
$page_ids = array();
foreach ( $pages as $slug => $p ) {
	$content = $p[1] ? efbts_seed_expand( file_get_contents( $EFBTS_SEED . '/content/' . $p[1] ), $media, $cta_id ) : '';
	$page_ids[ $slug ] = efbts_seed_post( array( 'post_type' => 'page', 'post_name' => $slug, 'post_title' => $p[0], 'post_content' => $content, 'menu_order' => $p[2] ) );
}
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $page_ids['home'] );
update_option( 'page_for_posts', $page_ids['news'] );
update_option( 'wp_page_for_privacy_policy', $page_ids['privacy'] );

/* ---------- 6. Events ---------- */
$zeffy_donate = 'https://www.zeffy.com/en-CA/donation-form/efbts-donations';
$events = array(
	array(
		'slug' => 'turn-up-the-heat-gala', 'title' => 'Turn Up The Heat Gala', 'order' => 1,
		'content' => "<p>Join us for the Edmonton Firefighter Burn Treatment Society’s (EFBTS) Turn Up The Heat Gala on Saturday, April 24, 2027, at the iconic Fantasyland Hotel in West Edmonton Mall. This unforgettable evening features a cocktail hour from 5:00–6:00 pm, followed by a plated dinner at 6:30 pm, live entertainment from the 2027 Turn Up The Heat calendar participants, and exciting raffle and 50/50 prizes.</p>\n<p>All proceeds support the Alberta Firefighters Burn Camp for Children, and burn treatment, research and recovery initiatives for burn survivors in Alberta and parts of western Canada. Reserve your table of 10 and help us make a difference in the lives of those affected by thermal injuries.</p>\n<p><strong>Tickets:</strong> available February 1, 2027.<br><strong>More info:</strong> <a href=\"mailto:gala@efbts.ca\">gala@efbts.ca</a></p>",
		'meta' => array(
			'efbts_event_date' => '2027-04-24',
			'efbts_event_time' => 'Cocktail hour 5:00–6:00 pm, plated dinner 6:30 pm',
			'efbts_event_place' => 'Fantasyland Hotel, West Edmonton Mall',
			'efbts_event_summary' => 'An evening of dinner, entertainment from the Turn Up The Heat calendar firefighters, raffle and 50/50 prizes. Tables of 10.',
			'efbts_event_link_url' => 'https://www.zeffy.com/en-CA/ticketing/efbts-gala',
			'efbts_event_link_label' => 'Buy gala tickets',
			'efbts_event_link2_url' => $zeffy_donate,
			'efbts_event_link2_label' => 'Donate',
			'efbts_event_show_ballot' => '1',
			'_thumbnail_id' => $media['turn-up-the-heat-gala-poster'] ?? 0,
		),
	),
	array(
		'slug' => 'edmonton-firefighters-golf-classic', 'title' => 'Edmonton Firefighters Golf Classic', 'order' => 2,
		'content' => "<p>Please join us for the 2027 Edmonton Firefighters Golf Classic at Red Tail Landing Golf and Country Club.</p>\n<p><strong>Tournament schedule</strong></p>\n<ul><li>Noon registration</li><li>1 pm shotgun start, 4-person Texas scramble</li><li>Buffet dinner reception and entertainment</li><li>Live and silent auctions to follow</li></ul>\n<p><strong>Registration includes</strong></p>\n<ul><li>18 holes with a power cart</li><li>Contests and prizes throughout the round</li><li>Prizes for top-scoring teams</li><li>Food and drink supplied throughout the tournament</li><li>Breakfast and prime rib lunch buffet</li></ul>\n<p><strong>Registration fee:</strong> $900 for a team of 4.</p>\n<p><strong>Sponsorship opportunities available.</strong> Email <a href=\"mailto:scott.elkow@efbts.ca\">scott.elkow@efbts.ca</a> for more info.</p>",
		'meta' => array(
			'efbts_event_date' => '2027-06-18',
			'efbts_event_time' => 'Noon registration, 1 pm shotgun start',
			'efbts_event_place' => 'Red Tail Landing Golf Club, 435 Airport Perimeter Rd #7, Edmonton International Airport, AB T9E 0V4',
			'efbts_event_summary' => '18 holes, a 4-person Texas scramble, dinner and live and silent auctions. $900 for a team of 4.',
			'efbts_event_link_url' => 'mailto:scott.elkow@efbts.ca?subject=Golf%20Classic%20registration',
			'efbts_event_link_label' => 'Register or sponsor by email',
			'efbts_event_link2_url' => $zeffy_donate,
			'efbts_event_link2_label' => 'Donate',
			'_thumbnail_id' => $media['golf-classic-poster'] ?? 0,
		),
	),
	array(
		'slug' => 'turn-up-the-heat-calendar', 'title' => 'Turn Up The Heat Calendar', 'order' => 3,
		'content' => "<p><strong>Calendars are out now!</strong> The calendar supports the Edmonton Firefighters Burn Treatment Society.</p>\n<p>If you have an order of 5 or more, please contact <a href=\"mailto:calendar@efbts.ca\">calendar@efbts.ca</a> directly to get a discount on shipping. For all other orders, use the checkout link below.</p>\n<h3>Fire Engine ABC's for Junior Fire Fighters</h3>\n<p>Looking for a great stocking stuffer for the little up-and-coming firefighter in your life? Check out this children's book created by a local Edmonton firefighter. Go through your ABC's while going through all the tools a firefighter needs. Books are $10.00 each and 100% of the proceeds go to help support EFBTS.</p>\n<p>Live in the Edmonton area and want to save on shipping? Email <a href=\"mailto:calendar@efbts.ca\">calendar@efbts.ca</a> to order a copy for local pick-up. Book orders can be combined with calendar orders.</p>",
		'meta' => array(
			'efbts_event_date_note' => 'On sale now',
			'efbts_event_place' => 'Online, with shipping or local pick-up in Edmonton',
			'efbts_event_summary' => 'The Turn Up The Heat Calendar is out now. Every calendar supports the society.',
			'efbts_event_link_url' => 'https://www.zeffy.com/en-CA/ticketing/2027-turn-up-the-heat-calendar',
			'efbts_event_link_label' => 'Buy a calendar',
			'efbts_event_link2_url' => 'mailto:calendar@efbts.ca',
			'efbts_event_link2_label' => 'Order 5+ or the ABC book',
			'_thumbnail_id' => $media['turn-up-the-heat-calendar'] ?? 0,
		),
	),
	array(
		'slug' => 'center-high-fire-truck-pull', 'title' => 'Center High Fire Truck Pull', 'order' => 4,
		'content' => "<p>The Center High Fire Truck Pull is a fun event that raises money for the burn treatment society. Teams of students compete to see who can pull the fire truck the fastest.</p>\n<p>Centre High partners with EFBTS for the annual truck pull, with a share of the proceeds from this engaging, fun event going to EFBTS. Click the button below to donate to the truck pull event.</p>",
		'meta' => array(
			'efbts_event_date_note' => 'Date to be announced',
			'efbts_event_place' => 'Centre High Campus, Edmonton',
			'efbts_event_summary' => 'Teams of students compete to see who can pull a fire truck the fastest.',
			'efbts_event_link_url' => 'https://www.zeffy.com/en-CA/peer-to-peer/efbts-truck-pull',
			'efbts_event_link_label' => 'Donate to the truck pull',
			'_thumbnail_id' => $media['edmonton-pumpers'] ?? 0,
		),
	),
);
foreach ( $events as $e ) {
	efbts_seed_post( array( 'post_type' => 'efbts_event', 'post_name' => $e['slug'], 'post_title' => $e['title'], 'post_content' => $e['content'], 'menu_order' => $e['order'] ), $e['meta'] );
}

/* ---------- 7. Sponsors (order and partner links as used on efbts.ca) ---------- */
$sponsors = array(
	array( 'University Hospital Foundation', 'sponsor-university-hospital-foundation', 'https://www.universityhospitalfoundation.ab.ca/', 'Advancing the health of Albertans by connecting generosity to support innovation and excellence at the U of A Hospital, Edmonton Clinic and Mazankowski Alberta Heart Institute.' ),
	array( 'Shell Scotford', 'sponsor-shell-scotford', 'https://www.shell.ca/en_ca/about-us/projects-and-sites/scotford.html', 'Thank you to Shell Scotford for your amazing support and $52,000 donation through your Goal Zero Program in 2021!' ),
	array( 'Valleyview Fire Department', 'sponsor-valleyview-fire-department', '', 'Valleyview Fire Department has supported EFBTS since 1984 and, to commemorate 40 years of commitment and dedication, donated $40,000.' ),
	array( 'Double Diamond Electronics', 'sponsor-double-diamond', 'https://doublediamondltd.com/', 'Double Diamond Electronics supports the Edmonton Firefighter Burn Treatment Society.' ),
	array( 'Wolfe Pack Warriors', 'sponsor-wolfe-pack-warriors', 'https://www.wolfepackwarriors.com/', 'In 2024 they donated $20,000 to AFFBC, and featured EFBTS on their Give, Amplify, Connect podcast.' ),
	array( 'Edmonton Fire Department Retirees', 'sponsor-edmonton-fire-retirees', 'https://www.edmontonfirefighters.com/Retirees', 'Thank you to our retirees who continue to support EFBTS.' ),
	array( 'Easter Seals Camp Horizon', 'sponsor-easter-seals-camp-horizon', 'https://easterseals.ab.ca/camp-horizon/', 'Thank you to Easter Seals for being the host camp location for the Alberta Firefighters Burn Camp for Children and supporting EFBTS.' ),
	array( 'West Edmonton Mall', 'sponsor-west-edmonton-mall', 'https://www.wem.ca', 'Thank you to West Edmonton Mall for your continued support for our Turn Up the Heat Calendar events.' ),
	array( 'ATCO Electric', 'sponsor-atco-electric', 'https://www.atco.com/en-ca/for-home/electricity.html', 'ATCO has been one of our longest and most committed sponsors. We could not do the work we do without them.' ),
	array( 'ECECAF', 'sponsor-ececaf', 'https://ececaf.ca/', 'The Edmonton Civic Employees Charitable Assistance Fund has sponsored over $700,000 to date, supporting education, upgrades to the burn unit and the burn research lab.' ),
	array( 'Empire Iron Works', 'sponsor-empire-iron-works', 'http://www.empireiron.com/', 'Every year Empire Iron Works Ltd. hosts a golf tournament for clients, vendors and employees, raising funds for a charity in our community.' ),
	array( 'SYC Brewing Co.', 'sponsor-syc-brewing', '', 'SYC Brewing Co. collaborated with firefighters from Station No. 23 to create the No. 23 brew. 100% of proceeds from sales went to EFBTS.' ),
	array( 'Centre High', 'sponsor-centre-high', '', 'Centre High partners with EFBTS for the annual Centre High Truck Pull, with a share of proceeds going to EFBTS.' ),
	array( 'Johnson Insurance', 'sponsor-johnson-insurance', '', 'Thank you to Johnson Insurance for donating $10,000 to EFBTS in 2022 and helping support our annual golf tournament.' ),
	array( 'Oil City Mechanical', 'sponsor-oil-city-mechanical', '', 'Oil City Mechanical supports EFBTS by running fundraising campaigns that donate $100 from each furnace/AC installation.' ),
	array( 'PetSmart Charities', 'sponsor-petsmart-charities', '', 'PetSmart participates in our Stuff-A-Truck event by donating plush toys for children admitted to the burn unit or seen in our Acute Burn Clinic.' ),
	array( 'CDI College', 'sponsor-cdi-college', 'https://www.cdicollege.ca/alberta/connect/news/cdi-college-raises-12-600-for-the-edmonton-firefighters-burn-treatment-society-at-5th-annual-charity-massage-a-thon/', 'CDI College raised more than $12,600 for the Edmonton Firefighters Burn Treatment Society.' ),
);
foreach ( $sponsors as $i => $s ) {
	efbts_seed_post( array( 'post_type' => 'efbts_sponsor', 'post_name' => sanitize_title( $s[0] ), 'post_title' => $s[0], 'menu_order' => $i + 1 ),
		array( 'efbts_sponsor_url' => $s[2], 'efbts_sponsor_note' => $s[3], '_thumbnail_id' => $media[ $s[1] ] ?? 0 ) );
}

/* ---------- 8. Stats (figures published on efbts.ca) ---------- */
$stats = array(
	array( '$13M', 'close to $13 million donated to the University Hospital Foundation since 1977, including gifts-in-kind' ),
	array( '10,000+', 'kids and adults treated in Western and Northern Canada' ),
	array( '$2.5M+', 'donated over the last 10 years to the Firefighters’ Burn Treatment Unit' ),
	array( '$100,000', 'raised in 2024 for a new LDI scanner' ),
);
foreach ( $stats as $i => $s ) {
	efbts_seed_post( array( 'post_type' => 'efbts_stat', 'post_name' => 'stat-' . ( $i + 1 ), 'post_title' => $s[0], 'menu_order' => $i + 1 ), array( 'efbts_stat_label' => $s[1] ) );
}

/* ---------- 9. History timeline (from efbts.ca) ---------- */
$timeline = array(
	array( '1977', 'Founded by a small group of firefighters who saw a need for a burn unit in Edmonton', '' ),
	array( '1977–1983', 'Magic Show fundraising raises a final total of $2,975,000', '' ),
	array( '1982', '11-bed unit opens at the University of Alberta Hospital, named the “Firefighters Burn Treatment Unit”', '' ),
	array( '1987', 'Hosted the first Alberta Burn Camp', '' ),
	array( '2008', 'Alberta Firefighters’ Burn Camp finds a new home at Easter Seals Camp Horizon', '' ),
	array( '2009', 'Became a member of the International Association of Burn Camps', '' ),
	array( '2010', 'Recipients of the John A. Moncrief Award, American Burn Foundation', '' ),
	array( '2012', 'Expanded the society with the appointment of Strathcona County Firefighters', '' ),
	array( '2013', 'Four active members honoured with the Queen’s Diamond Jubilee Medal', '' ),
	array( '2020', 'Began funding the Compassionate Cart on the burn unit', 'Snacks and drinks so families can stay at the bedside of a loved one receiving end-of-life care.' ),
	array( '2024', 'Purchased a new LDI scanner for the burn unit', 'Thanks to donors and sponsors, the society reached its $100,000 goal.' ),
);
foreach ( $timeline as $i => $t ) {
	efbts_seed_post( array( 'post_type' => 'efbts_timeline', 'post_name' => 'timeline-' . ( $i + 1 ), 'post_title' => $t[1], 'menu_order' => $i + 1 ), array( 'efbts_timeline_year' => $t[0], 'efbts_timeline_detail' => $t[2] ) );
}

/* ---------- 10. Gala ballot participants (placeholders; efbts.ca does not list them) ---------- */
for ( $i = 1; $i <= 20; $i++ ) {
	efbts_seed_post( array( 'post_type' => 'efbts_participant', 'post_name' => 'participant-' . $i, 'post_title' => 'Participant ' . $i, 'menu_order' => $i ), array( 'efbts_participant_note' => 'Placeholder name' ) );
}
if ( ! get_option( 'efbts_ballot' ) ) {
	update_option( 'efbts_ballot', efbts_ballot_settings() );
}

/* ---------- 11. News posts (facts from efbts.ca) ---------- */
$news = array(
	array( 'thank-you-new-ldi-scanner', 'Thank you! EFBTS purchased a new LDI scanner', 'ldi-scanner',
		"<!-- wp:paragraph -->\n<p>Through the hard work of fundraising and many great sponsors, EFBTS was able to purchase a new LDI machine to improve the treatment of burn survivors on the Edmonton Firefighters Burn Treatment Unit at the University of Alberta Hospital.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>An LDI machine is used to help support the clinical diagnosis of the depth of a burn injury. This critical piece of equipment can help diagnose the blood flow in a burn wound and the likelihood of a burn healing on its own or the need for surgical intervention.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Thank you to everyone who supported and helped us reach our goal of raising $100,000 for this project. Stay tuned for our next fundraising initiative.</p>\n<!-- /wp:paragraph -->" ),
	array( 'turn-up-the-heat-calendars-out-now', 'Turn Up The Heat Calendars are out now', 'turn-up-the-heat-calendar',
		"<!-- wp:paragraph -->\n<p>Calendars are out now! The Turn Up The Heat Calendar supports the Edmonton Firefighters Burn Treatment Society.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>If you have an order of 5 or more, please contact <a href=\"mailto:calendar@efbts.ca\">calendar@efbts.ca</a> directly to get a discount on shipping. For all other orders, <a href=\"https://www.zeffy.com/en-CA/ticketing/2027-turn-up-the-heat-calendar\">buy your calendar on Zeffy</a>.</p>\n<!-- /wp:paragraph -->" ),
	array( 'cdi-college-raises-12600', 'CDI College raised more than $12,600 for EFBTS', '',
		"<!-- wp:paragraph -->\n<p>CDI College raised more than $12,600 for the Edmonton Firefighters Burn Treatment Society at its 5th annual charity massage-a-thon. Thank you to everyone at CDI College.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p><a href=\"https://www.cdicollege.ca/alberta/connect/news/cdi-college-raises-12-600-for-the-edmonton-firefighters-burn-treatment-society-at-5th-annual-charity-massage-a-thon/\">Read CDI College's story</a></p>\n<!-- /wp:paragraph -->" ),
);
$t = time() - 3 * DAY_IN_SECONDS;
foreach ( $news as $i => $n ) {
	efbts_seed_post( array( 'post_type' => 'post', 'post_name' => $n[0], 'post_title' => $n[1], 'post_content' => $n[3], 'post_date' => wp_date( 'Y-m-d H:i:s', $t + $i * DAY_IN_SECONDS ) ),
		array( '_thumbnail_id' => $n[2] ? ( $media[ $n[2] ] ?? 0 ) : 0 ) );
}

flush_rewrite_rules( false );
efbts_seed_log( 'EFBTS seed complete.' );
