<?php
/**
 * Header and footer ("site chrome") blocks. Text, links and button URLs come from:
 *   - Appearance → Menus ("Main menu (header)" and "Footer links"), and
 *   - Settings → Site buttons & links (EFBTS Core plugin), with safe defaults below.
 */
defined( 'ABSPATH' ) || exit;

/** Site-wide settings with defaults. The EFBTS Core plugin provides the admin screen that edits these. */
function efbts_site_defaults() {
	return array(
		'brand_name'      => 'Edmonton Firefighters',
		'brand_tagline'   => 'Burn Treatment Society · since 1977',
		'footer_brand'    => 'EFBTS',
		'donate_label'    => 'Donate',
		'donate_url'      => 'https://www.zeffy.com/en-CA/donation-form/efbts-donations',
		'donate_bar_label'=> 'Donate now',
		'give_label'      => 'Ways to give',
		'give_url'        => '/donate/',
		'facebook_url'    => 'https://www.facebook.com/burntreatment',
		'instagram_url'   => 'https://www.instagram.com/efbts.ca/',
		'copyright'       => 'Copyright {year} by Edmonton Firefighter Burn Treatment Society',
	);
}

function efbts_site( $key ) {
	$defaults = efbts_site_defaults();
	$saved    = get_option( 'efbts_site', array() );
	$val      = ( is_array( $saved ) && isset( $saved[ $key ] ) && '' !== trim( (string) $saved[ $key ] ) ) ? $saved[ $key ] : ( isset( $defaults[ $key ] ) ? $defaults[ $key ] : '' );
	return $val;
}

/** Make a stored link absolute when it was saved as a site path like /donate/. */
function efbts_link( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) return '';
	if ( '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) return home_url( $url );
	return $url;
}

function efbts_is_external( $url ) {
	$h = wp_parse_url( $url, PHP_URL_HOST );
	return $h && $h !== wp_parse_url( home_url(), PHP_URL_HOST );
}

function efbts_link_attrs( $url ) {
	return efbts_is_external( $url ) ? ' target="_blank" rel="noopener noreferrer"' : '';
}

/** Menu items for a location as [label, url]. Falls back to defaults so a fresh install still has a menu. */
function efbts_menu_items( $location ) {
	$locs = get_nav_menu_locations();
	$out  = array();
	if ( ! empty( $locs[ $location ] ) ) {
		$items = wp_get_nav_menu_items( $locs[ $location ] );
		if ( $items ) {
			foreach ( $items as $it ) {
				if ( (int) $it->menu_item_parent ) continue;
				$out[] = array( 'label' => $it->title, 'url' => $it->url, 'id' => (int) $it->object_id, 'type' => $it->object );
			}
			return $out;
		}
	}
	if ( 'primary' === $location ) {
		foreach ( array( 'Events' => '/events/', 'Camp' => '/camp/', 'Calendar' => '/calendar/', 'Support' => '/support/', 'Survivors' => '/survivors/', 'Burn Week' => '/burn-week/', 'Contact' => '/contact/' ) as $l => $u ) {
			$out[] = array( 'label' => $l, 'url' => home_url( $u ), 'id' => 0, 'type' => 'custom' );
		}
	} else {
		$out = array(
			array( 'label' => 'Facebook', 'url' => efbts_site( 'facebook_url' ), 'id' => 0, 'type' => 'custom' ),
			array( 'label' => 'Instagram', 'url' => efbts_site( 'instagram_url' ), 'id' => 0, 'type' => 'custom' ),
			array( 'label' => 'Team office', 'url' => home_url( '/team-office/' ), 'id' => 0, 'type' => 'custom' ),
			array( 'label' => 'Privacy Statement', 'url' => home_url( '/privacy/' ), 'id' => 0, 'type' => 'custom' ),
			array( 'label' => 'Terms of Use', 'url' => home_url( '/terms/' ), 'id' => 0, 'type' => 'custom' ),
		);
	}
	return $out;
}

function efbts_is_current( $url ) {
	$req  = trailingslashit( strtok( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/', '?' ) );
	$path = trailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	$home = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	if ( $path === $home ) return $req === $home;
	return 0 === strpos( $req, $path );
}

function efbts_render_site_header() {
	$donate = efbts_link( efbts_site( 'donate_url' ) );
	$crest  = get_theme_file_uri( 'assets/crest.png' );
	$items  = efbts_menu_items( 'primary' );
	ob_start();
	?>
<a href="#content" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-3 focus:z-50 focus:bg-paper focus:px-3 focus:py-2 focus:text-ink">Skip to content</a>
<div class="wrap flex items-center gap-2 py-3">
	<a class="efbts-brand flex min-w-0 flex-1 items-center gap-2 rounded-md lg:flex-none" href="<?php echo esc_url( home_url( '/' ) ); ?>">
		<img src="<?php echo esc_url( $crest ); ?>" alt="" width="48" height="44" class="size-10 shrink-0 sm:size-12 object-contain">
		<span class="min-w-0"><span class="display block text-[15px] leading-none sm:text-lg xl:text-2xl efbts-brand-name"><?php echo esc_html( efbts_site( 'brand_name' ) ); ?></span><span class="mt-1 block text-[10px] leading-snug text-mist sm:text-xs efbts-brand-tagline"><?php echo esc_html( efbts_site( 'brand_tagline' ) ); ?></span></span>
	</a>
	<nav class="ml-auto hidden items-center gap-1 lg:flex" aria-label="Primary">
		<?php foreach ( $items as $it ) : $cur = efbts_is_current( $it['url'] ); ?>
		<a class="rounded-md px-2 py-2 text-sm font-semibold hover:text-paper data-[status=active]:text-paper text-mist"<?php echo $cur ? ' data-status="active" aria-current="page"' : ''; ?> href="<?php echo esc_url( $it['url'] ); ?>"><?php echo esc_html( $it['label'] ); ?></a>
		<?php endforeach; ?>
		<a class="btn btn-ember ml-2 efbts-header-donate" href="<?php echo esc_url( $donate ); ?>"<?php echo efbts_link_attrs( $donate ); ?>><?php echo esc_html( efbts_site( 'donate_label' ) ); ?></a>
	</nav>
	<div class="ml-auto flex shrink-0 items-center lg:hidden">
		<button type="button" class="efbts-menu-toggle grid size-11 place-items-center rounded-md text-paper" aria-expanded="false" aria-controls="mobile-nav">
			<span class="sr-only">Open menu</span>
			<svg class="efbts-icon-open" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16"></path><path d="M4 18h16"></path><path d="M4 6h16"></path></svg>
			<svg class="efbts-icon-close" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"></path><path d="m6 6 12 12"></path></svg>
		</button>
	</div>
</div>
<nav id="mobile-nav" class="border-t border-navy-mid bg-paper text-ink lg:hidden" aria-label="Mobile" hidden>
	<div class="wrap flex flex-col py-3">
		<?php $home = home_url( '/' ); ?>
		<a class="rounded-md px-2 py-3 text-lg font-semibold data-[status=active]:text-ember"<?php echo efbts_is_current( $home ) ? ' data-status="active" aria-current="page"' : ''; ?> href="<?php echo esc_url( $home ); ?>">Home</a>
		<?php foreach ( $items as $it ) : $cur = efbts_is_current( $it['url'] ); ?>
		<a class="rounded-md px-2 py-3 text-lg font-semibold data-[status=active]:text-ember"<?php echo $cur ? ' data-status="active" aria-current="page"' : ''; ?> href="<?php echo esc_url( $it['url'] ); ?>"><?php echo esc_html( $it['label'] ); ?></a>
		<?php endforeach; ?>
		<?php $give = efbts_link( efbts_site( 'give_url' ) ); ?>
		<a class="btn btn-ember mt-3" href="<?php echo esc_url( $give ); ?>"<?php echo efbts_link_attrs( $give ); ?>><?php echo esc_html( efbts_site( 'give_label' ) ); ?></a>
	</div>
</nav>
	<?php
	return ob_get_clean();
}

function efbts_render_site_footer() {
	$donate = efbts_link( efbts_site( 'donate_url' ) );
	$crest  = get_theme_file_uri( 'assets/crest.png' );
	$links  = efbts_menu_items( 'footer' );
	$copy   = str_replace( '{year}', wp_date( 'Y' ), efbts_site( 'copyright' ) );
	ob_start();
	?>
<div class="wrap flex flex-col gap-4 py-6 sm:flex-row sm:items-center sm:justify-between">
	<div class="flex items-center gap-3"><img src="<?php echo esc_url( $crest ); ?>" alt="" width="40" height="37" class="size-10 shrink-0 object-contain"><p class="display text-lg leading-none"><?php echo esc_html( efbts_site( 'footer_brand' ) ); ?></p></div>
	<a class="btn btn-ember sm:w-auto" href="<?php echo esc_url( $donate ); ?>"<?php echo efbts_link_attrs( $donate ); ?>><?php echo esc_html( efbts_site( 'donate_label' ) ); ?></a>
</div>
<div class="border-t border-navy-mid">
	<div class="wrap flex flex-col gap-2 py-4 text-sm text-mist sm:flex-row sm:items-center sm:justify-between">
		<p><?php echo esc_html( $copy ); ?></p>
		<p class="efbts-footer-links flex flex-wrap gap-x-3 gap-y-1">
			<?php $i = 0; foreach ( $links as $l ) : $u = efbts_link( $l['url'] ); if ( $i++ ) echo '<span aria-hidden="true">|</span>'; ?>
			<a class="underline decoration-mist underline-offset-4 hover:text-paper" href="<?php echo esc_url( $u ); ?>"<?php echo efbts_link_attrs( $u ); ?>><?php echo esc_html( $l['label'] ); ?></a>
			<?php endforeach; ?>
		</p>
	</div>
</div>
<div class="efbts-donate-bar fixed inset-x-0 bottom-0 z-30 border-t border-line bg-card px-4 py-3 lg:hidden">
	<a class="btn btn-ember w-full" href="<?php echo esc_url( $donate ); ?>"<?php echo efbts_link_attrs( $donate ); ?>><?php echo esc_html( efbts_site( 'donate_bar_label' ) ); ?></a>
</div>
	<?php
	return ob_get_clean();
}

add_action( 'init', function () {
	wp_register_script( 'efbts-chrome-editor', get_theme_file_uri( 'assets/chrome-editor.js' ), array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-block-editor' ), EFBTS_THEME_VERSION, true );
	register_block_type( 'efbts/site-header', array(
		'api_version'     => 3,
		'title'           => 'Site header',
		'category'        => 'theme',
		'editor_script'   => 'efbts-chrome-editor',
		'render_callback' => 'efbts_render_site_header',
		'supports'        => array( 'html' => false, 'inserter' => false ),
	) );
	register_block_type( 'efbts/site-footer', array(
		'api_version'     => 3,
		'title'           => 'Site footer',
		'category'        => 'theme',
		'editor_script'   => 'efbts-chrome-editor',
		'render_callback' => 'efbts_render_site_footer',
		'supports'        => array( 'html' => false, 'inserter' => false ),
	) );
} );
