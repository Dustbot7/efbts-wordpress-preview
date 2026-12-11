<?php
/**
 * Plain-English edit boxes for Events, Sponsors, Milestones, News and Vote participants.
 * Every label, date, link and button on those items is a field here — nothing is hard-coded in the theme.
 */
defined( 'ABSPATH' ) || exit;

function efbts_button_styles() {
	return array( 'ember' => 'Ember (main action)', 'navy' => 'Navy', 'line' => 'Outline' );
}

function efbts_field_defs() {
	$btn = function ( $n, $hint = '' ) {
		return array(
			"btn{$n}_label" => array( 'label' => "Button {$n}: text", 'type' => 'text', 'hint' => $hint ),
			"btn{$n}_url"   => array( 'label' => "Button {$n}: link", 'type' => 'text', 'hint' => 'A web address, a page path like /vote/, or an email address.' ),
			"btn{$n}_style" => array( 'label' => "Button {$n}: colour", 'type' => 'select', 'options' => efbts_button_styles() ),
		);
	};
	return array(
		'efbts_event' => array_merge(
			array(
				'date'    => array( 'label' => 'Date', 'type' => 'date', 'hint' => 'Pick the day for a dated event. A "days to go" countdown appears automatically. Leave empty for ongoing items.' ),
				'when'    => array( 'label' => 'When (if there is no date)', 'type' => 'text', 'hint' => 'For example: On sale through the year' ),
				'kind'    => array( 'label' => 'Label above the name', 'type' => 'text', 'hint' => 'For example: Upcoming, Ongoing, Community. Also shown in the Status column.' ),
				'venue'   => array( 'label' => 'Where', 'type' => 'text', 'hint' => 'For example: Fantasyland Hotel, West Edmonton Mall' ),
				'summary' => array( 'label' => 'Short description', 'type' => 'textarea', 'rows' => 3, 'hint' => 'One or two sentences. Shown on the home page card and the Events page.' ),
				'details' => array( 'label' => 'Details (one per line)', 'type' => 'textarea', 'rows' => 6, 'hint' => 'Each line becomes one row in the list under the description.' ),
			),
			$btn( 1 ), $btn( 2 ), $btn( 3 ),
			array(
				'anchor'  => array( 'label' => 'Short link name', 'type' => 'text', 'hint' => 'Used in links like /events/#gala. Lowercase, no spaces.' ),
				'on_home' => array( 'label' => 'Show a card on the home page', 'type' => 'checkbox', 'hint' => 'Only dated, upcoming events appear on the home page.' ),
				'fit'     => array( 'label' => 'Picture', 'type' => 'select', 'options' => array( 'contain' => 'Show the whole picture (posters)', 'cover' => 'Fill the box (photos)' ) ),
			)
		),
		'efbts_sponsor' => array(
			'url' => array( 'label' => 'Link (optional)', 'type' => 'url', 'hint' => 'Where the logo goes when tapped. Leave empty for no link.' ),
		),
		'efbts_milestone' => array(
			'text' => array( 'label' => 'What happened', 'type' => 'textarea', 'rows' => 3, 'hint' => 'One sentence. The year goes in the title above.' ),
		),
		'efbts_news' => array(
			'date_label' => array( 'label' => 'Date shown on the list', 'type' => 'text', 'hint' => 'For example: November 2026 or 2026 season. Leave empty to show the month and year it was published.' ),
			'fit'        => array( 'label' => 'Picture on the News page', 'type' => 'select', 'options' => array( 'contain' => 'Show the whole picture (posters)', 'cover' => 'Fill the box (photos)' ) ),
		),
	);
}

add_action( 'add_meta_boxes', function () {
	$titles = array( 'efbts_event' => 'Event details', 'efbts_sponsor' => 'Sponsor link', 'efbts_milestone' => 'Milestone', 'efbts_news' => 'News list settings' );
	foreach ( efbts_field_defs() as $type => $fields ) {
		add_meta_box( 'efbts_fields', $titles[ $type ], 'efbts_render_fields_box', $type, 'normal', 'high', array( 'type' => $type ) );
	}
	add_meta_box( 'efbts_participant_help', 'How this works', function () {
		echo '<p>Type the name above, add a photo with <strong>Set photo</strong> (optional — a letter is shown without one), then press <strong>Publish</strong>. The person appears on the /vote page straight away.</p><p>Use <strong>Order</strong> (under Attributes) or <em>Vote → Change order</em> to set the order guests see. To take someone off the ballot, move them to the Trash.</p>';
	}, 'efbts_participant', 'normal', 'high' );
} );

/* Short helper lines right under the title. */
add_action( 'edit_form_after_title', function ( $post ) {
	$help = array(
		'efbts_event'     => 'Fill in the boxes below. Set the picture with <strong>Featured image</strong> on the right. Use the <strong>Order</strong> box to place events that have no date.',
		'efbts_sponsor'   => 'Upload the logo with <strong>Set logo</strong> on the right. Use <em>Sponsors → Change order</em> to move logos.',
		'efbts_milestone' => 'Use <em>Milestones → Change order</em> to move it up or down the list.',
	);
	if ( isset( $help[ $post->post_type ] ) ) echo '<p class="description" style="margin:8px 0 0;font-size:14px">' . wp_kses_post( $help[ $post->post_type ] ) . '</p>';
} );

function efbts_render_fields_box( $post, $box ) {
	$type = $box['args']['type'];
	wp_nonce_field( 'efbts_fields_' . $post->ID, 'efbts_fields_nonce' );
	echo '<table class="form-table" role="presentation"><tbody>';
	foreach ( efbts_field_defs()[ $type ] as $key => $f ) {
		$id  = 'efbts_' . $key;
		$val = get_post_meta( $post->ID, '_efbts_' . $key, true );
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $f['label'] ) . '</label></th><td>';
		switch ( $f['type'] ) {
			case 'textarea':
				echo '<textarea class="large-text" rows="' . (int) ( isset( $f['rows'] ) ? $f['rows'] : 3 ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '">' . esc_textarea( $val ) . '</textarea>';
				break;
			case 'select':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '">';
				foreach ( $f['options'] as $k => $l ) echo '<option value="' . esc_attr( $k ) . '"' . selected( $val, $k, false ) . '>' . esc_html( $l ) . '</option>';
				echo '</select>';
				break;
			case 'checkbox':
				echo '<label><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="1"' . checked( $val, '1', false ) . '> Yes</label>';
				break;
			case 'date':
				echo '<input type="date" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( $val ) . '">';
				break;
			default:
				echo '<input type="text" class="regular-text" style="width:100%;max-width:40rem" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( $val ) . '">';
		}
		if ( ! empty( $f['hint'] ) ) echo '<p class="description">' . esc_html( $f['hint'] ) . '</p>';
		echo '</td></tr>';
	}
	echo '</tbody></table>';
}

add_action( 'save_post', function ( $post_id, $post ) {
	$defs = efbts_field_defs();
	if ( ! isset( $defs[ $post->post_type ] ) ) return;
	if ( ! isset( $_POST['efbts_fields_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['efbts_fields_nonce'] ) ), 'efbts_fields_' . $post_id ) ) return;
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
	if ( ! current_user_can( 'edit_post', $post_id ) ) return;
	foreach ( $defs[ $post->post_type ] as $key => $f ) {
		$name = 'efbts_' . $key;
		$raw  = isset( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : '';
		switch ( $f['type'] ) {
			case 'textarea': $v = sanitize_textarea_field( $raw ); break;
			case 'checkbox': $v = $raw ? '1' : ''; break;
			case 'date':     $v = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : ''; break;
			case 'url':      $v = esc_url_raw( trim( $raw ) ); break;
			case 'select':   $v = array_key_exists( $raw, $f['options'] ) ? $raw : ''; break;
			default:
				$v = sanitize_text_field( $raw );
				if ( 'anchor' === $key ) $v = sanitize_title( $v );
		}
		if ( '' === $v ) delete_post_meta( $post_id, '_efbts_' . $key );
		else update_post_meta( $post_id, '_efbts_' . $key, $v );
	}
}, 10, 2 );

/* List-screen columns that make sense to a volunteer. */
add_filter( 'manage_efbts_event_posts_columns', function ( $c ) {
	return array( 'cb' => $c['cb'], 'title' => 'Event', 'efbts_when' => 'When', 'efbts_home' => 'On home page', 'date' => 'Last changed' );
} );
add_action( 'manage_efbts_event_posts_custom_column', function ( $col, $id ) {
	$p = get_post( $id );
	if ( 'efbts_when' === $col ) {
		echo esc_html( efbts_event_when( $p ) );
		$d = efbts_days_until( efbts_meta( $id, 'date' ) );
		if ( null !== $d && $d >= 0 ) echo '<br><span class="description">' . (int) $d . ' days to go</span>';
	}
	if ( 'efbts_home' === $col ) echo efbts_meta( $id, 'on_home' ) ? 'Yes' : '—';
}, 10, 2 );

foreach ( array( 'efbts_sponsor', 'efbts_milestone', 'efbts_participant' ) as $efbts_t ) {
	add_filter( "manage_{$efbts_t}_posts_columns", function ( $c ) use ( $efbts_t ) {
		$out = array( 'cb' => $c['cb'] );
		if ( 'efbts_milestone' !== $efbts_t ) $out['efbts_img'] = 'efbts_sponsor' === $efbts_t ? 'Logo' : 'Photo';
		$out['title'] = 'efbts_milestone' === $efbts_t ? 'Year' : 'Name';
		if ( 'efbts_milestone' === $efbts_t ) $out['efbts_text'] = 'What happened';
		if ( 'efbts_sponsor' === $efbts_t ) $out['efbts_url'] = 'Link';
		$out['menu_order'] = 'Order';
		return $out;
	} );
	add_action( "manage_{$efbts_t}_posts_custom_column", function ( $col, $id ) {
		if ( 'efbts_img' === $col ) echo get_the_post_thumbnail( $id, array( 80, 60 ), array( 'style' => 'max-height:48px;width:auto' ) ) ?: '—';
		if ( 'efbts_text' === $col ) echo esc_html( efbts_meta( $id, 'text' ) );
		if ( 'efbts_url' === $col ) { $u = efbts_meta( $id, 'url' ); echo $u ? '<a href="' . esc_url( $u ) . '" target="_blank" rel="noopener">' . esc_html( wp_parse_url( $u, PHP_URL_HOST ) ) . '</a>' : '—'; }
		if ( 'menu_order' === $col ) echo (int) get_post_field( 'menu_order', $id );
	}, 10, 2 );
	add_action( 'pre_get_posts', function ( $q ) use ( $efbts_t ) {
		if ( is_admin() && $q->is_main_query() && $efbts_t === $q->get( 'post_type' ) && ! $q->get( 'orderby' ) ) {
			$q->set( 'orderby', array( 'menu_order' => 'ASC', 'date' => 'ASC' ) );
		}
	} );
}
