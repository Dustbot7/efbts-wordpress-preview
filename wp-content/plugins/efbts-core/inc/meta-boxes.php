<?php
defined( 'ABSPATH' ) || exit;

/**
 * Plain labelled fields for each content type. One definition drives
 * the form, saving and sanitising.
 */
function efbts_field_defs() {
	return array(
		'efbts_event' => array(
			'title'  => 'Event details (shown on the Events page and the home page)',
			'fields' => array(
				'efbts_event_date'      => array( 'label' => 'Date', 'type' => 'date', 'help' => 'Pick the event day. Leave blank if the date is not set yet.' ),
				'efbts_event_date_note' => array( 'label' => 'Date note (only used if Date is blank)', 'type' => 'text', 'help' => 'e.g. "Date to be announced" or "On sale now".' ),
				'efbts_event_time'      => array( 'label' => 'Time', 'type' => 'text', 'help' => 'e.g. Cocktails 5:00–6:00 pm, dinner 6:30 pm' ),
				'efbts_event_place'     => array( 'label' => 'Place', 'type' => 'text', 'help' => 'Venue name and city or address.' ),
				'efbts_event_summary'   => array( 'label' => 'Short summary', 'type' => 'textarea', 'help' => 'One or two sentences. Shown in the home page and date table. Longer details go in the big text box above.' ),
				'efbts_event_link_url'  => array( 'label' => 'Main button link', 'type' => 'url', 'help' => 'Tickets or donation page, e.g. a Zeffy link.' ),
				'efbts_event_link_label'=> array( 'label' => 'Main button text', 'type' => 'text', 'help' => 'e.g. Buy gala tickets' ),
				'efbts_event_link2_url' => array( 'label' => 'Second button link (optional)', 'type' => 'url' ),
				'efbts_event_link2_label'=> array( 'label' => 'Second button text (optional)', 'type' => 'text' ),
				'efbts_event_show_ballot'=> array( 'label' => 'Show the gala ranking ballot under this event', 'type' => 'checkbox' ),
			),
		),
		'efbts_sponsor' => array(
			'title'  => 'Sponsor details',
			'fields' => array(
				'efbts_sponsor_url'  => array( 'label' => 'Website link', 'type' => 'url', 'help' => 'Where the logo links to. Leave blank for no link.' ),
				'efbts_sponsor_note' => array( 'label' => 'Short thank-you note (optional)', 'type' => 'textarea' ),
			),
			'after'  => 'Set the logo in the <strong>Sponsor logo</strong> box on the right. To change the order, use <strong>Sponsors → Change order</strong>.',
		),
		'efbts_stat' => array(
			'title'  => 'Stat details',
			'fields' => array(
				'efbts_stat_label' => array( 'label' => 'What the number means', 'type' => 'text', 'help' => 'e.g. kids and adults treated in Western and Northern Canada' ),
			),
			'after'  => 'Put the big number in the title box at the top.',
		),
		'efbts_timeline' => array(
			'title'  => 'Timeline details',
			'fields' => array(
				'efbts_timeline_year'   => array( 'label' => 'Year', 'type' => 'text', 'help' => 'e.g. 1987 or 1977–1983' ),
				'efbts_timeline_detail' => array( 'label' => 'More detail (optional)', 'type' => 'textarea' ),
			),
		),
		'efbts_participant' => array(
			'title'  => 'Participant details',
			'fields' => array(
				'efbts_participant_note' => array( 'label' => 'Short note (optional)', 'type' => 'text', 'help' => 'e.g. fire station or calendar month.' ),
			),
			'after'  => 'Add a photo in the <strong>Photo</strong> box on the right. To change the order on the ballot, use <strong>Gala ballot → Change order</strong>. Moving a participant to the Trash removes them from the ballot; points they already received stay in the saved results.',
		),
	);
}

add_action( 'add_meta_boxes', function () {
	foreach ( efbts_field_defs() as $type => $def ) {
		add_meta_box( 'efbts_fields_' . $type, $def['title'], 'efbts_render_fields_box', $type, 'normal', 'high', array( 'type' => $type ) );
	}
} );

/** For types without the big content editor, put the details box right under the title. */
add_action( 'edit_form_after_title', function ( $post ) {
	if ( in_array( $post->post_type, array( 'efbts_event' ), true ) ) {
		echo '<p class="description" style="margin:12px 0 4px;font-size:14px">Write the full event details in the big box below. Date, place and buttons are in <strong>Event details</strong> further down. The poster goes in <strong>Poster image</strong> on the right. To hide an event, change Status to Draft or move it to the Trash.</p>';
	}
} );

function efbts_render_fields_box( $post, $box ) {
	$type = $box['args']['type'];
	$defs = efbts_field_defs();
	$def  = $defs[ $type ];
	wp_nonce_field( 'efbts_save_fields', 'efbts_fields_nonce' );
	echo '<table class="form-table efbts-fields" role="presentation"><tbody>';
	foreach ( $def['fields'] as $key => $f ) {
		$val = get_post_meta( $post->ID, $key, true );
		$id  = esc_attr( $key );
		echo '<tr><th scope="row"><label for="' . $id . '">' . esc_html( $f['label'] ) . '</label></th><td>';
		switch ( $f['type'] ) {
			case 'textarea':
				echo '<textarea class="large-text" rows="3" id="' . $id . '" name="' . $id . '">' . esc_textarea( $val ) . '</textarea>';
				break;
			case 'checkbox':
				echo '<label><input type="checkbox" id="' . $id . '" name="' . $id . '" value="1" ' . checked( $val, '1', false ) . '> Yes</label>';
				break;
			case 'date':
				echo '<input type="date" id="' . $id . '" name="' . $id . '" value="' . esc_attr( $val ) . '">';
				break;
			case 'url':
				echo '<input type="url" class="large-text" id="' . $id . '" name="' . $id . '" value="' . esc_attr( $val ) . '" placeholder="https://">';
				break;
			default:
				echo '<input type="text" class="large-text" id="' . $id . '" name="' . $id . '" value="' . esc_attr( $val ) . '">';
		}
		if ( ! empty( $f['help'] ) ) {
			echo '<p class="description">' . esc_html( $f['help'] ) . '</p>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
	if ( ! empty( $def['after'] ) ) {
		echo '<p class="description" style="font-size:13px">' . wp_kses_post( $def['after'] ) . '</p>';
	}
}

add_action( 'save_post', function ( $post_id, $post ) {
	$defs = efbts_field_defs();
	if ( ! isset( $defs[ $post->post_type ] ) ) {
		return;
	}
	if ( ! isset( $_POST['efbts_fields_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['efbts_fields_nonce'] ) ), 'efbts_save_fields' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	foreach ( $defs[ $post->post_type ]['fields'] as $key => $f ) {
		$raw = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
		switch ( $f['type'] ) {
			case 'checkbox': $val = $raw ? '1' : ''; break;
			case 'url':      $val = esc_url_raw( trim( $raw ) ); break;
			case 'textarea': $val = sanitize_textarea_field( $raw ); break;
			case 'date':     $val = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : ''; break;
			default:         $val = sanitize_text_field( $raw );
		}
		if ( '' === $val ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $val );
		}
	}
}, 10, 2 );

/* ---------- Helpful list-table columns ---------- */

add_filter( 'manage_efbts_event_posts_columns', function ( $cols ) {
	return array( 'cb' => $cols['cb'], 'title' => 'Event', 'efbts_date' => 'Date', 'efbts_place' => 'Place', 'efbts_poster' => 'Poster', 'date' => 'Status' );
} );
add_action( 'manage_efbts_event_posts_custom_column', function ( $col, $id ) {
	if ( 'efbts_date' === $col ) echo esc_html( efbts_event_date_label( $id, 'M j, Y' ) );
	if ( 'efbts_place' === $col ) echo esc_html( efbts_meta( $id, 'efbts_event_place' ) );
	if ( 'efbts_poster' === $col ) echo get_the_post_thumbnail( $id, array( 60, 60 ) );
}, 10, 2 );

foreach ( array( 'efbts_sponsor', 'efbts_participant', 'efbts_stat', 'efbts_timeline' ) as $efbts_type ) {
	add_filter( "manage_{$efbts_type}_posts_columns", function ( $cols ) use ( $efbts_type ) {
		$new = array( 'cb' => $cols['cb'], 'efbts_order' => 'Order' );
		if ( in_array( $efbts_type, array( 'efbts_sponsor', 'efbts_participant' ), true ) ) {
			$new['efbts_img'] = 'efbts_sponsor' === $efbts_type ? 'Logo' : 'Photo';
		}
		$new['title'] = 'efbts_stat' === $efbts_type ? 'Number' : 'Name';
		if ( 'efbts_stat' === $efbts_type ) $new['efbts_extra'] = 'Meaning';
		if ( 'efbts_timeline' === $efbts_type ) { $new['title'] = 'What happened'; $new['efbts_extra'] = 'Year'; }
		if ( 'efbts_sponsor' === $efbts_type ) $new['efbts_extra'] = 'Link';
		if ( 'efbts_participant' === $efbts_type ) $new['efbts_extra'] = 'Note';
		return $new;
	} );
	add_action( "manage_{$efbts_type}_posts_custom_column", function ( $col, $id ) use ( $efbts_type ) {
		if ( 'efbts_order' === $col ) echo (int) get_post_field( 'menu_order', $id );
		if ( 'efbts_img' === $col ) echo get_the_post_thumbnail( $id, array( 60, 60 ), array( 'style' => 'max-height:48px;width:auto' ) );
		if ( 'efbts_extra' === $col ) {
			$map = array( 'efbts_stat' => 'efbts_stat_label', 'efbts_timeline' => 'efbts_timeline_year', 'efbts_sponsor' => 'efbts_sponsor_url', 'efbts_participant' => 'efbts_participant_note' );
			echo esc_html( efbts_meta( $id, $map[ $efbts_type ] ) );
		}
	}, 10, 2 );
	add_action( 'pre_get_posts', function ( $q ) use ( $efbts_type ) {
		if ( is_admin() && $q->is_main_query() && $efbts_type === $q->get( 'post_type' ) && ! $q->get( 'orderby' ) ) {
			$q->set( 'orderby', array( 'menu_order' => 'ASC', 'date' => 'ASC' ) );
		}
	} );
}
