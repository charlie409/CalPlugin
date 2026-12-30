<?php
/**
 * Admin screens for events, types, and settings.
 *
 * @package CalPlugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI.
 */
class CalPlugin_Admin {

	/**
	 * Register admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_calplugin_save_event', array( __CLASS__, 'handle_save_event' ) );
		add_action( 'admin_post_calplugin_event_action', array( __CLASS__, 'handle_event_action' ) );
		add_action( 'admin_post_calplugin_save_type', array( __CLASS__, 'handle_save_type' ) );
		add_action( 'admin_post_calplugin_delete_type', array( __CLASS__, 'handle_delete_type' ) );
		add_action( 'admin_post_calplugin_save_settings', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_calplugin_import', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_calplugin_create_calendar', array( __CLASS__, 'handle_create_calendar' ) );
		add_action( 'admin_post_calplugin_rename_calendar', array( __CLASS__, 'handle_rename_calendar' ) );
		add_action( 'admin_post_calplugin_delete_calendar', array( __CLASS__, 'handle_delete_calendar' ) );
		add_action( 'admin_post_calplugin_save_venue', array( __CLASS__, 'handle_save_venue' ) );
		add_action( 'admin_post_calplugin_delete_venue', array( __CLASS__, 'handle_delete_venue' ) );
		add_action( 'admin_post_calplugin_save_host', array( __CLASS__, 'handle_save_host' ) );
		add_action( 'admin_post_calplugin_delete_host', array( __CLASS__, 'handle_delete_host' ) );
		add_filter( 'plugin_action_links_' . CALPLUGIN_BASENAME, array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Admin menu.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Event Calendar', 'calplugin' ),
			__( 'Event Calendar', 'calplugin' ),
			'edit_posts',
			'calplugin',
			array( __CLASS__, 'render_events' ),
			'dashicons-calendar-alt',
			26
		);
		add_submenu_page( 'calplugin', __( 'Events', 'calplugin' ), __( 'Events', 'calplugin' ), 'edit_posts', 'calplugin', array( __CLASS__, 'render_events' ) );
		add_submenu_page( 'calplugin', __( 'Add event', 'calplugin' ), __( 'Add event', 'calplugin' ), 'edit_posts', 'calplugin-event', array( __CLASS__, 'render_event_editor' ) );
		add_submenu_page( 'calplugin', __( 'Calendars', 'calplugin' ), __( 'Calendars', 'calplugin' ), 'manage_options', 'calplugin-calendars', array( __CLASS__, 'render_calendars' ) );
		add_submenu_page( 'calplugin', __( 'Settings', 'calplugin' ), __( 'Settings', 'calplugin' ), 'manage_options', 'calplugin-settings', array( __CLASS__, 'render_settings' ) );
		add_submenu_page( 'calplugin', __( 'Embed', 'calplugin' ), __( 'Publish', 'calplugin' ), 'edit_posts', 'calplugin-embed', array( __CLASS__, 'render_embed' ) );
		add_submenu_page( 'calplugin', __( 'Import', 'calplugin' ), __( 'Import', 'calplugin' ), 'edit_posts', 'calplugin-import', array( __CLASS__, 'render_import' ) );
		add_submenu_page( 'calplugin', __( 'Event types', 'calplugin' ), __( 'Event types', 'calplugin' ), 'edit_posts', 'calplugin-types', array( __CLASS__, 'render_types' ) );
		add_submenu_page( 'calplugin', __( 'Venues', 'calplugin' ), __( 'Venues', 'calplugin' ), 'edit_posts', 'calplugin-venues', array( __CLASS__, 'render_venues' ) );
		add_submenu_page( 'calplugin', __( 'Hosts', 'calplugin' ), __( 'Hosts', 'calplugin' ), 'edit_posts', 'calplugin-hosts', array( __CLASS__, 'render_hosts' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=calplugin' ) ) . '">' . esc_html__( 'Events', 'calplugin' ) . '</a>';
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=calplugin-settings' ) ) . '">' . esc_html__( 'Settings', 'calplugin' ) . '</a>';
		return $links;
	}

	/**
	 * Admin assets.
	 *
	 * @param string $hook Current screen.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'calplugin' ) ) {
			return;
		}
		wp_enqueue_style( 'calplugin-admin', CALPLUGIN_URL . 'admin/css/admin.css', array(), CALPLUGIN_VERSION );
		wp_enqueue_media();
		wp_enqueue_script( 'calplugin-admin', CALPLUGIN_URL . 'admin/js/admin.js', array( 'jquery' ), CALPLUGIN_VERSION, true );
		wp_localize_script(
			'calplugin-admin',
			'calpluginAdmin',
			array(
				'chooseImage' => __( 'Choose event image', 'calplugin' ),
				'useImage'    => __( 'Use this image', 'calplugin' ),
			)
		);
	}

	/**
	 * Start panel: which calendar, its shortcode, and the next step.
	 *
	 * @param string $calendar_id Calendar id, or empty for the default calendar.
	 * @param string $current Current screen key.
	 */
	private static function render_start( $calendar_id, $current ) {
		$calendar_id = CalPlugin_Calendars::resolve( $calendar_id );
		$calendar    = CalPlugin_Calendars::get( $calendar_id );
		$name        = $calendar ? $calendar['name'] : __( 'Calendar', 'calplugin' );
		$input_id    = 'calplugin-start-shortcode-' . $calendar_id;
		?>
		<div class="calplugin-start">
			<div>
				<p class="calplugin-kicker"><?php esc_html_e( 'You are working on', 'calplugin' ); ?></p>
				<h2><?php echo esc_html( $name ); ?></h2>
				<p class="calplugin-help"><?php esc_html_e( 'Copy this shortcode onto a page, or add the Event Calendar block and choose this calendar.', 'calplugin' ); ?></p>
				<?php self::render_shortcode_field( $calendar_id, $input_id ); ?>
			</div>
			<div>
				<p class="calplugin-kicker"><?php esc_html_e( 'Next step', 'calplugin' ); ?></p>
				<div class="calplugin-steps">
					<?php if ( 'events' !== $current ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin&calendar=' . rawurlencode( $calendar_id ) ) ); ?>"><?php esc_html_e( 'See events', 'calplugin' ); ?></a>
					<?php endif; ?>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin-event&calendar=' . rawurlencode( $calendar_id ) ) ); ?>"><?php esc_html_e( 'Add an event', 'calplugin' ); ?></a>
					<?php if ( current_user_can( 'manage_options' ) && 'settings' !== $current ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin-settings&calendar=' . rawurlencode( $calendar_id ) ) ); ?>"><?php esc_html_e( 'Change the look', 'calplugin' ); ?></a>
					<?php endif; ?>
					<?php if ( 'embed' !== $current ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin-embed' ) ); ?>"><?php esc_html_e( 'Publish', 'calplugin' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Calendar picker used on the main screens.
	 *
	 * @param string $calendar_id Selected calendar id.
	 * @param string $page Admin page slug.
	 */
	private static function render_calendar_switch( $calendar_id, $page, $allow_all = false ) {
		$calendars = CalPlugin_Calendars::all();
		if ( count( $calendars ) < 2 ) {
			return;
		}
		?>
		<p class="calplugin-calendar-switch">
			<span><?php esc_html_e( 'Calendar', 'calplugin' ); ?></span>
			<?php if ( $allow_all ) : ?>
				<a class="button <?php echo '' === (string) $calendar_id ? 'button-primary' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $page ) ); ?>"><?php esc_html_e( 'All calendars', 'calplugin' ); ?></a>
			<?php endif; ?>
			<?php foreach ( $calendars as $item ) : ?>
				<a class="button <?php echo (string) $item['id'] === (string) $calendar_id ? 'button-primary' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $page . '&calendar=' . rawurlencode( (string) $item['id'] ) ) ); ?>"><?php echo esc_html( $item['name'] ); ?></a>
			<?php endforeach; ?>
		</p>
		<?php
	}

	/**
	 * Shortcode field with a copy button.
	 *
	 * @param string $calendar_id Calendar id.
	 * @param string $input_id Input id.
	 */
	private static function render_shortcode_field( $calendar_id, $input_id ) {
		?>
		<p class="calplugin-shortcode">
			<input type="text" readonly id="<?php echo esc_attr( $input_id ); ?>" value="<?php echo esc_attr( CalPlugin_Calendars::shortcode( $calendar_id ) ); ?>" />
			<button type="button" class="button" data-calplugin-copy="<?php echo esc_attr( $input_id ); ?>" data-copied="<?php esc_attr_e( 'Copied', 'calplugin' ); ?>"><?php esc_html_e( 'Copy shortcode', 'calplugin' ); ?></button>
		</p>
		<?php
	}

	/**
	 * Settings checkbox with an optional short help line.
	 *
	 * @param string $name Field name.
	 * @param array  $settings Settings.
	 * @param string $label Label.
	 * @param string $help Help text.
	 */
	private static function render_toggle( $name, $settings, $label, $help = '' ) {
		?>
		<label class="calplugin-toggle">
			<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( ! empty( $settings[ $name ] ) ); ?> />
			<span>
				<?php echo esc_html( $label ); ?>
				<?php if ( $help ) : ?>
					<small><?php echo esc_html( $help ); ?></small>
				<?php endif; ?>
			</span>
		</label>
		<?php
	}

	/**
	 * Events list.
	 */
	public static function render_events() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot manage events.', 'calplugin' ) );
		}

		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'upcoming'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$calendar = isset( $_GET['calendar'] ) ? sanitize_text_field( wp_unslash( $_GET['calendar'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status   = ( 'hidden' === $tab ) ? 'draft' : array( 'publish', 'draft' );
		$events   = CalPlugin_Events::query_events(
			array(
				'status'   => $status,
				'search'   => $search,
				'order'    => ( 'past' === $tab ) ? 'DESC' : 'ASC',
				'calendar' => $calendar,
			)
		);
		$calendars = CalPlugin_Calendars::all();

		$now = current_time( 'timestamp' );
		$filtered = array();
		foreach ( $events as $event ) {
			$upcoming = self::event_is_upcoming( $event, $now );
			if ( 'upcoming' === $tab && ! $upcoming ) {
				continue;
			}
			if ( 'past' === $tab && $upcoming ) {
				continue;
			}
			if ( 'hidden' === $tab && 'draft' !== $event['status'] ) {
				continue;
			}
			if ( 'upcoming' === $tab && 'publish' !== $event['status'] ) {
				continue;
			}
			if ( 'past' === $tab && 'publish' !== $event['status'] ) {
				continue;
			}
			$filtered[] = $event;
		}

		$notice = isset( $_GET['calplugin_notice'] ) ? sanitize_key( wp_unslash( $_GET['calplugin_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$focus  = $calendar ? CalPlugin_Calendars::resolve( $calendar ) : CalPlugin_Calendars::default_id();
		?>
		<div class="wrap calplugin-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Events', 'calplugin' ); ?></h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin-event' . ( $calendar ? '&calendar=' . rawurlencode( $calendar ) : '' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add event', 'calplugin' ); ?></a>
			<hr class="wp-header-end" />
			<p class="calplugin-lead"><?php esc_html_e( 'Add the events people should see, then publish the calendar on a page.', 'calplugin' ); ?></p>
			<?php self::notice( $notice ); ?>
			<?php self::render_calendar_switch( $calendar ? $focus : '', 'calplugin', true ); ?>
			<?php self::render_start( $focus, 'events' ); ?>
			<?php if ( ! $calendar && count( $calendars ) > 1 ) : ?>
				<p class="calplugin-help"><?php esc_html_e( 'The shortcode above is for the default calendar. Choose another calendar to see its shortcode and events.', 'calplugin' ); ?></p>
			<?php endif; ?>
			<nav class="nav-tab-wrapper">
				<?php
				$tabs = array(
					'upcoming' => __( 'Upcoming', 'calplugin' ),
					'past'     => __( 'Past', 'calplugin' ),
					'hidden'   => __( 'Hidden', 'calplugin' ),
					'all'      => __( 'All', 'calplugin' ),
				);
				foreach ( $tabs as $key => $label ) {
					$url = admin_url( 'admin.php?page=calplugin&tab=' . $key . ( $calendar ? '&calendar=' . rawurlencode( $calendar ) : '' ) );
					printf(
						'<a href="%s" class="nav-tab %s">%s</a>',
						esc_url( $url ),
						$tab === $key ? 'nav-tab-active' : '',
						esc_html( $label )
					);
				}
				?>
			</nav>
			<form method="get" class="calplugin-search">
				<input type="hidden" name="page" value="calplugin" />
				<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>" />
				<?php if ( $calendar ) : ?>
					<input type="hidden" name="calendar" value="<?php echo esc_attr( (string) $calendar ); ?>" />
				<?php endif; ?>
				<p class="search-box">
					<label class="screen-reader-text" for="calplugin-event-search"><?php esc_html_e( 'Search events', 'calplugin' ); ?></label>
					<input type="search" id="calplugin-event-search" name="s" value="<?php echo esc_attr( $search ); ?>" />
					<?php submit_button( __( 'Search events', 'calplugin' ), '', '', false ); ?>
				</p>
			</form>
			<table class="widefat striped calplugin-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Event', 'calplugin' ); ?></th>
						<th><?php esc_html_e( 'Calendar', 'calplugin' ); ?></th>
						<th><?php esc_html_e( 'When', 'calplugin' ); ?></th>
						<th><?php esc_html_e( 'Location', 'calplugin' ); ?></th>
						<th><?php esc_html_e( 'Type', 'calplugin' ); ?></th>
						<th><?php esc_html_e( 'Status', 'calplugin' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'calplugin' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( ! $filtered ) : ?>
					<tr><td colspan="7"><?php esc_html_e( 'No events in this list.', 'calplugin' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $filtered as $event ) : ?>
					<tr>
						<td>
							<span class="calplugin-swatch" style="background:<?php echo esc_attr( $event['color'] ); ?>"></span>
							<strong><a href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin-event&event_id=' . $event['id'] ) ); ?>"><?php echo esc_html( $event['title'] ); ?></a></strong>
						</td>
						<td><?php echo esc_html( isset( $calendars[ $event['calendar_id'] ]['name'] ) ? $calendars[ $event['calendar_id'] ]['name'] : $event['calendar_id'] ); ?></td>
						<td><?php echo esc_html( self::format_when( $event ) ); ?></td>
						<td><?php echo esc_html( $event['location'] ? $event['location'] : '—' ); ?></td>
						<td><?php echo esc_html( $event['type'] ? $event['type']['name'] : '—' ); ?></td>
						<td><?php echo 'publish' === $event['status'] ? esc_html__( 'Visible', 'calplugin' ) : esc_html__( 'Hidden', 'calplugin' ); ?></td>
						<td class="calplugin-actions">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin-event&event_id=' . $event['id'] ) ); ?>"><?php esc_html_e( 'Edit', 'calplugin' ); ?></a>
							<?php
							self::action_link( $event['id'], 'duplicate', __( 'Duplicate', 'calplugin' ) );
							if ( 'publish' === $event['status'] ) {
								self::action_link( $event['id'], 'hide', __( 'Hide', 'calplugin' ) );
							} else {
								self::action_link( $event['id'], 'show', __( 'Show', 'calplugin' ) );
							}
							self::action_link( $event['id'], 'delete', __( 'Delete', 'calplugin' ), true );
							?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Event editor.
	 */
	public static function render_event_editor() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot manage events.', 'calplugin' ) );
		}

		$event_id = isset( $_GET['event_id'] ) ? (int) $_GET['event_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$event    = $event_id ? CalPlugin_Events::get_event( $event_id ) : null;
		if ( $event_id && ! $event ) {
			wp_die( esc_html__( 'That event could not be found.', 'calplugin' ) );
		}

		$defaults = array(
			'id'           => 0,
			'title'        => '',
			'description'  => '',
			'status'       => 'publish',
			'start'        => current_time( 'Y-m-d' ) . ' 09:00:00',
			'end'          => current_time( 'Y-m-d' ) . ' 10:00:00',
			'all_day'      => false,
			'location'     => '',
			'address'      => '',
			'timezone'     => '',
			'video_url'    => '',
			'location_url' => '',
			'link'         => '',
			'button_text'  => '',
			'custom_color' => '',
			'host'         => '',
			'tags'         => array(),
			'repeat'       => 'none',
			'repeat_until' => '',
			'type'         => null,
			'image_id'     => 0,
			'image'        => '',
			'calendar_id'  => isset( $_GET['calendar'] ) ? CalPlugin_Calendars::resolve( sanitize_text_field( wp_unslash( $_GET['calendar'] ) ) ) : CalPlugin_Calendars::default_id(), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
		$event     = $event ? array_merge( $defaults, $event ) : $defaults;
		$calendars = CalPlugin_Calendars::all();
		$types    = CalPlugin_Events::get_types();
		$notice   = isset( $_GET['calplugin_notice'] ) ? sanitize_key( wp_unslash( $_GET['calplugin_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$error    = isset( $_GET['calplugin_error'] ) ? sanitize_text_field( wp_unslash( $_GET['calplugin_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap calplugin-admin">
			<h1><?php echo $event['id'] ? esc_html__( 'Edit event', 'calplugin' ) : esc_html__( 'Add event', 'calplugin' ); ?></h1>
			<p class="calplugin-lead"><?php esc_html_e( 'Choose the calendar this event belongs to, then fill in the date and place. Save when you are done.', 'calplugin' ); ?></p>
			<?php self::notice( $notice ); ?>
			<?php if ( $error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="calplugin-form">
				<input type="hidden" name="action" value="calplugin_save_event" />
				<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $event['id'] ); ?>" />
				<?php wp_nonce_field( 'calplugin_save_event' ); ?>
				<label class="calplugin-field calplugin-event-calendar">
					<span><?php esc_html_e( 'Show this event on', 'calplugin' ); ?></span>
					<select name="calendar_id">
						<?php foreach ( $calendars as $item ) : ?>
							<option value="<?php echo esc_attr( (string) $item['id'] ); ?>" <?php selected( (string) $event['calendar_id'], (string) $item['id'] ); ?>><?php echo esc_html( $item['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>

				<div class="calplugin-grid">
					<div class="calplugin-main">
						<label>
							<span><?php esc_html_e( 'Title', 'calplugin' ); ?></span>
							<input type="text" name="title" required value="<?php echo esc_attr( $event['title'] ); ?>" />
						</label>
						<label>
							<span><?php esc_html_e( 'Description', 'calplugin' ); ?></span>
							<textarea name="description" rows="8"><?php echo esc_textarea( $event['description'] ); ?></textarea>
						</label>
						<div class="calplugin-row">
							<label>
								<span><?php esc_html_e( 'Start date', 'calplugin' ); ?></span>
								<input type="date" name="start_date" required value="<?php echo esc_attr( substr( $event['start'], 0, 10 ) ); ?>" />
							</label>
							<label>
								<span><?php esc_html_e( 'Start time', 'calplugin' ); ?></span>
								<input type="time" name="start_time" value="<?php echo esc_attr( substr( $event['start'], 11, 5 ) ); ?>" data-calplugin-time />
							</label>
						</div>
						<div class="calplugin-row">
							<label>
								<span><?php esc_html_e( 'End date', 'calplugin' ); ?></span>
								<input type="date" name="end_date" value="<?php echo esc_attr( substr( $event['end'] ? $event['end'] : $event['start'], 0, 10 ) ); ?>" />
							</label>
							<label>
								<span><?php esc_html_e( 'End time', 'calplugin' ); ?></span>
								<input type="time" name="end_time" value="<?php echo esc_attr( substr( $event['end'] ? $event['end'] : $event['start'], 11, 5 ) ); ?>" data-calplugin-time />
							</label>
						</div>
						<label class="calplugin-check">
							<input type="checkbox" name="all_day" value="1" <?php checked( $event['all_day'] ); ?> data-calplugin-all-day />
							<span><?php esc_html_e( 'All day', 'calplugin' ); ?></span>
						</label>
						<div class="calplugin-row">
							<label>
								<span><?php esc_html_e( 'Repeat', 'calplugin' ); ?></span>
								<select name="repeat">
									<?php
									$repeats = array(
										'none'    => __( 'Does not repeat', 'calplugin' ),
										'daily'   => __( 'Daily', 'calplugin' ),
										'weekly'  => __( 'Weekly', 'calplugin' ),
										'monthly' => __( 'Monthly', 'calplugin' ),
										'yearly'  => __( 'Yearly', 'calplugin' ),
									);
									foreach ( $repeats as $value => $label ) {
										printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $event['repeat'], $value, false ), esc_html( $label ) );
									}
									?>
								</select>
							</label>
							<label>
								<span><?php esc_html_e( 'Repeat until', 'calplugin' ); ?></span>
								<input type="date" name="repeat_until" value="<?php echo esc_attr( $event['repeat_until'] ); ?>" />
							</label>
						</div>
					</div>
					<div class="calplugin-side">
						<label>
							<span><?php esc_html_e( 'Venue', 'calplugin' ); ?></span>
							<input type="text" name="location" list="calplugin-venue-list" value="<?php echo esc_attr( $event['location'] ); ?>" />
							<datalist id="calplugin-venue-list">
								<?php foreach ( CalPlugin_Events::venues() as $venue ) : ?>
									<option value="<?php echo esc_attr( $venue['name'] ); ?>"></option>
								<?php endforeach; ?>
							</datalist>
						</label>
						<label>
							<span><?php esc_html_e( 'Address', 'calplugin' ); ?></span>
							<input type="text" name="address" value="<?php echo esc_attr( $event['address'] ); ?>" />
						</label>
						<label>
							<span><?php esc_html_e( 'Time zone', 'calplugin' ); ?></span>
							<input type="text" name="timezone" value="<?php echo esc_attr( $event['timezone'] ); ?>" placeholder="<?php echo esc_attr( wp_timezone_string() ); ?>" />
						</label>
						<label>
							<span><?php esc_html_e( 'Video URL', 'calplugin' ); ?></span>
							<input type="url" name="video_url" value="<?php echo esc_attr( $event['video_url'] ); ?>" placeholder="https://" />
						</label>
						<label>
							<span><?php esc_html_e( 'Location link', 'calplugin' ); ?></span>
							<input type="url" name="location_url" value="<?php echo esc_attr( $event['location_url'] ); ?>" placeholder="https://" />
						</label>
						<label>
							<span><?php esc_html_e( 'Host', 'calplugin' ); ?></span>
							<input type="text" name="host" list="calplugin-host-list" value="<?php echo esc_attr( $event['host'] ); ?>" />
							<datalist id="calplugin-host-list">
								<?php foreach ( CalPlugin_Events::hosts() as $host_name ) : ?>
									<option value="<?php echo esc_attr( $host_name ); ?>"></option>
								<?php endforeach; ?>
							</datalist>
						</label>
						<label>
							<span><?php esc_html_e( 'Event type', 'calplugin' ); ?></span>
							<select name="type_id">
								<option value="0"><?php esc_html_e( 'None', 'calplugin' ); ?></option>
								<?php foreach ( $types as $type ) : ?>
									<option value="<?php echo esc_attr( (string) $type['id'] ); ?>" <?php selected( $event['type'] ? (int) $event['type']['id'] : 0, (int) $type['id'] ); ?>><?php echo esc_html( $type['name'] ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<label>
							<span><?php esc_html_e( 'Color', 'calplugin' ); ?></span>
							<input type="color" name="color" value="<?php echo esc_attr( $event['custom_color'] ? $event['custom_color'] : ( $event['type'] ? $event['type']['color'] : '#0f6e6b' ) ); ?>" data-calplugin-color />
							<label class="calplugin-check">
								<input type="checkbox" name="custom_color" value="1" <?php checked( (bool) $event['custom_color'] ); ?> data-calplugin-custom-color />
								<span><?php esc_html_e( 'Use a custom color for this event', 'calplugin' ); ?></span>
							</label>
						</label>
						<label>
							<span><?php esc_html_e( 'Tags', 'calplugin' ); ?></span>
							<input type="text" name="tags" value="<?php echo esc_attr( implode( ', ', $event['tags'] ) ); ?>" placeholder="<?php esc_attr_e( 'music, evening', 'calplugin' ); ?>" />
						</label>
						<label>
							<span><?php esc_html_e( 'Link', 'calplugin' ); ?></span>
							<input type="url" name="link" value="<?php echo esc_attr( $event['link'] ); ?>" placeholder="https://" />
						</label>
						<label>
							<span><?php esc_html_e( 'Button text', 'calplugin' ); ?></span>
							<input type="text" name="button_text" value="<?php echo esc_attr( $event['button_text'] ); ?>" placeholder="<?php esc_attr_e( 'Get tickets', 'calplugin' ); ?>" />
						</label>
						<div class="calplugin-image">
							<span><?php esc_html_e( 'Image', 'calplugin' ); ?></span>
							<input type="hidden" name="image_id" id="calplugin-image-id" value="<?php echo esc_attr( (string) $event['image_id'] ); ?>" />
							<div id="calplugin-image-preview">
								<?php if ( $event['image'] ) : ?>
									<img src="<?php echo esc_url( $event['image'] ); ?>" alt="" />
								<?php endif; ?>
							</div>
							<button type="button" class="button" id="calplugin-choose-image"><?php esc_html_e( 'Choose image', 'calplugin' ); ?></button>
							<button type="button" class="button" id="calplugin-remove-image"><?php esc_html_e( 'Remove image', 'calplugin' ); ?></button>
						</div>
						<label>
							<span><?php esc_html_e( 'Visibility', 'calplugin' ); ?></span>
							<select name="status">
								<option value="publish" <?php selected( $event['status'], 'publish' ); ?>><?php esc_html_e( 'Visible on the calendar', 'calplugin' ); ?></option>
								<option value="draft" <?php selected( $event['status'], 'draft' ); ?>><?php esc_html_e( 'Hidden', 'calplugin' ); ?></option>
							</select>
						</label>
					</div>
				</div>
				<div class="calplugin-savebar">
					<?php submit_button( $event['id'] ? __( 'Update event', 'calplugin' ) : __( 'Create event', 'calplugin' ), 'primary', 'submit', false ); ?>
					<span class="calplugin-help"><?php esc_html_e( 'The event appears on the calendar you chose above.', 'calplugin' ); ?></span>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Event types screen.
	 */
	public static function render_types() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot manage events.', 'calplugin' ) );
		}
		$types  = CalPlugin_Events::get_types();
		$edit_id = isset( $_GET['type_id'] ) ? (int) $_GET['type_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing = null;
		foreach ( $types as $type ) {
			if ( (int) $type['id'] === $edit_id ) {
				$editing = $type;
			}
		}
		$notice = isset( $_GET['calplugin_notice'] ) ? sanitize_key( wp_unslash( $_GET['calplugin_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap calplugin-admin">
			<h1><?php esc_html_e( 'Event types', 'calplugin' ); ?></h1>
			<p class="calplugin-lead"><?php esc_html_e( 'Types group events and give them a color. Visitors can filter by type when that filter is on.', 'calplugin' ); ?></p>
			<?php self::notice( $notice ); ?>
			<div class="calplugin-grid">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="calplugin-side">
					<h2><?php echo $editing ? esc_html__( 'Edit type', 'calplugin' ) : esc_html__( 'Add type', 'calplugin' ); ?></h2>
					<input type="hidden" name="action" value="calplugin_save_type" />
					<input type="hidden" name="type_id" value="<?php echo esc_attr( (string) ( $editing ? $editing['id'] : 0 ) ); ?>" />
					<?php wp_nonce_field( 'calplugin_save_type' ); ?>
					<label>
						<span><?php esc_html_e( 'Name', 'calplugin' ); ?></span>
						<input type="text" name="name" required value="<?php echo esc_attr( $editing ? $editing['name'] : '' ); ?>" />
					</label>
					<label>
						<span><?php esc_html_e( 'Color', 'calplugin' ); ?></span>
						<input type="color" name="color" value="<?php echo esc_attr( $editing ? $editing['color'] : '#0f6e6b' ); ?>" />
					</label>
					<?php submit_button( $editing ? __( 'Update type', 'calplugin' ) : __( 'Add type', 'calplugin' ) ); ?>
				</form>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Type', 'calplugin' ); ?></th>
							<th><?php esc_html_e( 'Events', 'calplugin' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'calplugin' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php if ( ! $types ) : ?>
						<tr><td colspan="3"><?php esc_html_e( 'No event types yet.', 'calplugin' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $types as $type ) : ?>
						<tr>
							<td><span class="calplugin-swatch" style="background:<?php echo esc_attr( $type['color'] ); ?>"></span> <?php echo esc_html( $type['name'] ); ?></td>
							<td><?php echo esc_html( (string) $type['count'] ); ?></td>
							<td>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin-types&type_id=' . $type['id'] ) ); ?>"><?php esc_html_e( 'Edit', 'calplugin' ); ?></a>
								|
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=calplugin_delete_type&type_id=' . $type['id'] ), 'calplugin_delete_type_' . $type['id'] ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this event type?', 'calplugin' ) ); ?>');"><?php esc_html_e( 'Delete', 'calplugin' ); ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}

	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot change calendar settings.', 'calplugin' ) );
		}
		$calendar_id = isset( $_GET['calendar'] ) ? CalPlugin_Calendars::resolve( sanitize_text_field( wp_unslash( $_GET['calendar'] ) ) ) : CalPlugin_Calendars::default_id(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$settings    = CalPlugin_Plugin::settings( $calendar_id );
		$notice      = isset( $_GET['calplugin_notice'] ) ? sanitize_key( wp_unslash( $_GET['calplugin_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sections    = array(
			'title'    => __( 'Title', 'calplugin' ),
			'visitors' => __( 'What visitors see', 'calplugin' ),
			'layout'   => __( 'Layout', 'calplugin' ),
			'dates'    => __( 'Dates and times', 'calplugin' ),
			'cards'    => __( 'Event cards', 'calplugin' ),
			'look'     => __( 'Look', 'calplugin' ),
			'popup'    => __( 'Event popup', 'calplugin' ),
			'carousel' => __( 'Carousel and slider', 'calplugin' ),
			'language' => __( 'Language', 'calplugin' ),
			'advanced' => __( 'Advanced', 'calplugin' ),
		);
		?>
		<div class="wrap calplugin-admin">
			<h1><?php esc_html_e( 'Calendar settings', 'calplugin' ); ?></h1>
			<p class="calplugin-lead"><?php esc_html_e( 'Change how this calendar looks. Save when you are done. Other calendars keep their own settings.', 'calplugin' ); ?></p>
			<?php self::notice( $notice ); ?>
			<?php self::render_calendar_switch( $calendar_id, 'calplugin-settings' ); ?>
			<?php self::render_start( $calendar_id, 'settings' ); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="calplugin-form calplugin-settings">
				<input type="hidden" name="action" value="calplugin_save_settings" />
				<input type="hidden" name="calendar_id" value="<?php echo esc_attr( (string) $calendar_id ); ?>" />
				<?php wp_nonce_field( 'calplugin_save_settings' ); ?>
				<div class="calplugin-settings-layout">
					<nav class="calplugin-section-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'calplugin' ); ?>">
						<?php foreach ( $sections as $id => $label ) : ?>
							<a href="#calplugin-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a>
						<?php endforeach; ?>
					</nav>
					<div>
						<section class="calplugin-panel" id="calplugin-title">
							<h2><?php esc_html_e( 'Title', 'calplugin' ); ?></h2>
							<p class="calplugin-help"><?php esc_html_e( 'The heading and caption at the top of the calendar. Uncheck a box to hide that piece.', 'calplugin' ); ?></p>
							<label class="calplugin-field">
								<span><?php esc_html_e( 'Widget title', 'calplugin' ); ?></span>
								<input class="regular-text" type="text" id="widget_title" name="widget_title" value="<?php echo esc_attr( $settings['widget_title'] ); ?>" />
							</label>
							<?php self::render_toggle( 'show_title', $settings, __( 'Show the title', 'calplugin' ), __( 'Turn this off to hide the heading above the calendar.', 'calplugin' ) ); ?>
							<label class="calplugin-field">
								<span><?php esc_html_e( 'Caption', 'calplugin' ); ?></span>
								<input class="large-text" type="text" name="widget_caption" value="<?php echo esc_attr( $settings['widget_caption'] ); ?>" placeholder="<?php esc_attr_e( 'A short line under the title', 'calplugin' ); ?>" />
							</label>
							<?php self::render_toggle( 'show_caption', $settings, __( 'Show the caption', 'calplugin' ) ); ?>
						</section>

						<section class="calplugin-panel" id="calplugin-visitors">
							<h2><?php esc_html_e( 'What visitors see', 'calplugin' ); ?></h2>
							<p class="calplugin-help"><?php esc_html_e( 'Checked items appear on the public calendar. Uncheck anything you want to hide.', 'calplugin' ); ?></p>
							<div class="calplugin-toggles">
								<?php
								self::render_toggle( 'show_nav', $settings, __( 'Date navigation', 'calplugin' ), __( 'Previous, next, and Today.', 'calplugin' ) );
								self::render_toggle( 'show_period', $settings, __( 'Period heading', 'calplugin' ), __( 'The month, week, or day name.', 'calplugin' ) );
								self::render_toggle( 'show_weekdays', $settings, __( 'Month weekday labels', 'calplugin' ), __( 'Sun, Mon, and the rest of the month header.', 'calplugin' ) );
								self::render_toggle( 'show_pager', $settings, __( 'Pagination', 'calplugin' ), __( 'Previous and next pages on list layouts.', 'calplugin' ) );
								self::render_toggle( 'show_group_headings', $settings, __( 'Group headings', 'calplugin' ), __( 'Year, month, or day labels when events are grouped.', 'calplugin' ) );
								self::render_toggle( 'show_filters', $settings, __( 'Filters', 'calplugin' ) );
								self::render_toggle( 'show_search', $settings, __( 'Search', 'calplugin' ) );
								self::render_toggle( 'show_view_switcher', $settings, __( 'View switcher', 'calplugin' ), __( 'Lets visitors change the layout.', 'calplugin' ) );
								self::render_toggle( 'filter_type', $settings, __( 'Event type filter', 'calplugin' ) );
								self::render_toggle( 'filter_date', $settings, __( 'Date filter', 'calplugin' ) );
								self::render_toggle( 'filter_venue', $settings, __( 'Venue filter', 'calplugin' ) );
								self::render_toggle( 'filter_host', $settings, __( 'Host filter', 'calplugin' ) );
								self::render_toggle( 'filter_tags', $settings, __( 'Tags filter', 'calplugin' ) );
								self::render_toggle( 'show_past', $settings, __( 'Show past events', 'calplugin' ) );
								self::render_toggle( 'visitor_local_time', $settings, __( 'Show times in the visitor’s time zone', 'calplugin' ) );
								self::render_toggle( 'enable_add_to_cal', $settings, __( 'Add to calendar', 'calplugin' ) );
								self::render_toggle( 'enable_share', $settings, __( 'Share buttons', 'calplugin' ) );
								self::render_toggle( 'enable_schema', $settings, __( 'Schema.org event markup', 'calplugin' ), __( 'Helps search engines read the events.', 'calplugin' ) );
								self::render_toggle( 'show_print', $settings, __( 'Print button', 'calplugin' ) );
								?>
							</div>
							<div class="calplugin-fields" style="margin-top:16px;">
								<label class="calplugin-field">
									<span><?php esc_html_e( 'Filters style', 'calplugin' ); ?></span>
									<select name="filters_style">
										<option value="inline" <?php selected( $settings['filters_style'], 'inline' ); ?>><?php esc_html_e( 'Inline', 'calplugin' ); ?></option>
										<option value="popup" <?php selected( $settings['filters_style'], 'popup' ); ?>><?php esc_html_e( 'Popup', 'calplugin' ); ?></option>
									</select>
								</label>
								<label class="calplugin-field">
									<span><?php esc_html_e( 'Past events to show', 'calplugin' ); ?></span>
									<input type="number" min="1" max="100" name="past_limit" value="<?php echo esc_attr( (string) $settings['past_limit'] ); ?>" />
								</label>
							</div>
						</section>

						<section class="calplugin-panel" id="calplugin-layout">
							<h2><?php esc_html_e( 'Layout', 'calplugin' ); ?></h2>
							<p class="calplugin-help"><?php esc_html_e( 'Choose the starting view and how many events appear at once.', 'calplugin' ); ?></p>
							<div class="calplugin-fields">
								<label class="calplugin-field">
									<span><?php esc_html_e( 'Default view', 'calplugin' ); ?></span>
									<select id="default_view" name="default_view">
										<?php foreach ( CalPlugin_Plugin::views() as $view ) : ?>
											<option value="<?php echo esc_attr( $view ); ?>" <?php selected( $settings['default_view'], $view ); ?>><?php echo esc_html( ucfirst( $view ) ); ?></option>
										<?php endforeach; ?>
									</select>
								</label>
								<label class="calplugin-field">
									<span><?php esc_html_e( 'Group events by', 'calplugin' ); ?></span>
									<select name="group_by">
										<?php foreach ( array( 'none' => __( 'None', 'calplugin' ), 'year' => __( 'Year', 'calplugin' ), 'month' => __( 'Month', 'calplugin' ), 'day' => __( 'Day', 'calplugin' ) ) as $value => $label ) : ?>
											<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['group_by'], $value ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Events per page', 'calplugin' ); ?></span><input type="number" min="1" max="48" name="events_per_page" value="<?php echo esc_attr( (string) $settings['events_per_page'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Events per page on mobile', 'calplugin' ); ?></span><input type="number" min="1" max="48" name="events_per_page_mobile" value="<?php echo esc_attr( (string) $settings['events_per_page_mobile'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Rows per page', 'calplugin' ); ?></span><input type="number" min="1" max="20" name="rows_per_page" value="<?php echo esc_attr( (string) $settings['rows_per_page'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Rows per page on mobile', 'calplugin' ); ?></span><input type="number" min="1" max="20" name="rows_per_page_mobile" value="<?php echo esc_attr( (string) $settings['rows_per_page_mobile'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Masonry events per page', 'calplugin' ); ?></span><input type="number" min="1" max="48" name="masonry_per_page" value="<?php echo esc_attr( (string) $settings['masonry_per_page'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Masonry events per page on mobile', 'calplugin' ); ?></span><input type="number" min="1" max="48" name="masonry_per_page_mobile" value="<?php echo esc_attr( (string) $settings['masonry_per_page_mobile'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Width in pixels, or 0 for full width', 'calplugin' ); ?></span><input type="number" min="0" max="2400" name="calendar_width" value="<?php echo esc_attr( (string) $settings['calendar_width'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Space between events', 'calplugin' ); ?></span><input type="number" min="0" max="64" name="event_spacing" value="<?php echo esc_attr( (string) $settings['event_spacing'] ); ?>" /></label>
							</div>
						</section>

						<section class="calplugin-panel" id="calplugin-dates">
							<h2><?php esc_html_e( 'Dates and times', 'calplugin' ); ?></h2>
							<div class="calplugin-fields">
								<label class="calplugin-field">
									<span><?php esc_html_e( 'Week starts on', 'calplugin' ); ?></span>
									<select id="week_starts_on" name="week_starts_on">
										<option value="0" <?php selected( (string) $settings['week_starts_on'], '0' ); ?>><?php esc_html_e( 'Sunday', 'calplugin' ); ?></option>
										<option value="1" <?php selected( (string) $settings['week_starts_on'], '1' ); ?>><?php esc_html_e( 'Monday', 'calplugin' ); ?></option>
									</select>
								</label>
								<label class="calplugin-field">
									<span><?php esc_html_e( 'Time format', 'calplugin' ); ?></span>
									<select id="time_format" name="time_format">
										<option value="12" <?php selected( $settings['time_format'], '12' ); ?>><?php esc_html_e( '12-hour', 'calplugin' ); ?></option>
										<option value="24" <?php selected( $settings['time_format'], '24' ); ?>><?php esc_html_e( '24-hour', 'calplugin' ); ?></option>
									</select>
								</label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Week and day start hour', 'calplugin' ); ?></span><input type="number" min="0" max="23" name="week_start_hour" value="<?php echo esc_attr( (string) $settings['week_start_hour'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Week and day end hour', 'calplugin' ); ?></span><input type="number" min="1" max="24" name="week_end_hour" value="<?php echo esc_attr( (string) $settings['week_end_hour'] ); ?>" /></label>
							</div>
						</section>

						<section class="calplugin-panel" id="calplugin-cards">
							<h2><?php esc_html_e( 'Event cards', 'calplugin' ); ?></h2>
							<p class="calplugin-help"><?php esc_html_e( 'Choose which details appear on each event.', 'calplugin' ); ?></p>
							<div class="calplugin-toggles">
								<?php
								self::render_toggle( 'show_image', $settings, __( 'Image', 'calplugin' ) );
								self::render_toggle( 'show_time', $settings, __( 'Time', 'calplugin' ) );
								self::render_toggle( 'show_venue', $settings, __( 'Venue', 'calplugin' ) );
								self::render_toggle( 'show_type', $settings, __( 'Event type', 'calplugin' ) );
								self::render_toggle( 'show_excerpt', $settings, __( 'Description', 'calplugin' ) );
								self::render_toggle( 'show_tags', $settings, __( 'Tags', 'calplugin' ) );
								self::render_toggle( 'show_date', $settings, __( 'Date', 'calplugin' ) );
								self::render_toggle( 'show_weekday', $settings, __( 'Day of week', 'calplugin' ) );
								self::render_toggle( 'show_button', $settings, __( 'Button', 'calplugin' ) );
								self::render_toggle( 'show_map', $settings, __( 'Map in the event popup', 'calplugin' ) );
								?>
							</div>
							<div class="calplugin-fields" style="margin-top:16px;">
								<label class="calplugin-field">
									<span><?php esc_html_e( 'Description display', 'calplugin' ); ?></span>
									<select name="description_mode">
										<option value="short" <?php selected( $settings['description_mode'], 'short' ); ?>><?php esc_html_e( 'Short', 'calplugin' ); ?></option>
										<option value="full" <?php selected( $settings['description_mode'], 'full' ); ?>><?php esc_html_e( 'Full', 'calplugin' ); ?></option>
									</select>
								</label>
								<label class="calplugin-field">
									<span><?php esc_html_e( 'Preview text length', 'calplugin' ); ?></span>
									<select name="excerpt_length">
										<option value="brief" <?php selected( $settings['excerpt_length'], 'brief' ); ?>><?php esc_html_e( 'Brief', 'calplugin' ); ?></option>
										<option value="extended" <?php selected( $settings['excerpt_length'], 'extended' ); ?>><?php esc_html_e( 'Extended', 'calplugin' ); ?></option>
									</select>
								</label>
								<label class="calplugin-field">
									<span><?php esc_html_e( 'Default button text', 'calplugin' ); ?></span>
									<input class="regular-text" type="text" id="button_text" name="button_text" value="<?php echo esc_attr( $settings['button_text'] ); ?>" />
								</label>
								<label class="calplugin-field">
									<span><?php esc_html_e( 'Message when there are no events', 'calplugin' ); ?></span>
									<input class="large-text" type="text" id="empty_message" name="empty_message" value="<?php echo esc_attr( $settings['empty_message'] ); ?>" />
								</label>
							</div>
						</section>

						<section class="calplugin-panel" id="calplugin-look">
							<h2><?php esc_html_e( 'Look', 'calplugin' ); ?></h2>
							<div class="calplugin-fields">
								<label class="calplugin-field">
									<span><?php esc_html_e( 'Theme', 'calplugin' ); ?></span>
									<select name="theme_preset">
										<?php foreach ( array( 'light', 'outline', 'soft', 'deep', 'dark', 'dark-outline' ) as $preset ) : ?>
											<option value="<?php echo esc_attr( $preset ); ?>" <?php selected( $settings['theme_preset'], $preset ); ?>><?php echo esc_html( ucwords( str_replace( '-', ' ', $preset ) ) ); ?></option>
										<?php endforeach; ?>
									</select>
								</label>
								<label class="calplugin-field">
									<span><?php esc_html_e( 'Title alignment', 'calplugin' ); ?></span>
									<select name="title_align">
										<option value="left" <?php selected( $settings['title_align'], 'left' ); ?>><?php esc_html_e( 'Left', 'calplugin' ); ?></option>
										<option value="center" <?php selected( $settings['title_align'], 'center' ); ?>><?php esc_html_e( 'Center', 'calplugin' ); ?></option>
										<option value="right" <?php selected( $settings['title_align'], 'right' ); ?>><?php esc_html_e( 'Right', 'calplugin' ); ?></option>
									</select>
								</label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Accent color', 'calplugin' ); ?></span><input type="color" id="accent_color" name="accent_color" value="<?php echo esc_attr( $settings['accent_color'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Background', 'calplugin' ); ?></span><input type="color" name="background_color" value="<?php echo esc_attr( $settings['background_color'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Title color', 'calplugin' ); ?></span><input type="color" name="title_color" value="<?php echo esc_attr( $settings['title_color'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Text color', 'calplugin' ); ?></span><input type="color" name="text_color" value="<?php echo esc_attr( $settings['text_color'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Title size', 'calplugin' ); ?></span><input type="number" min="16" max="48" name="title_size" value="<?php echo esc_attr( (string) $settings['title_size'] ); ?>" /></label>
							</div>
						</section>

						<section class="calplugin-panel" id="calplugin-popup">
							<h2><?php esc_html_e( 'Event popup', 'calplugin' ); ?></h2>
							<p class="calplugin-help"><?php esc_html_e( 'Choose what happens when someone opens an event, and what the popup includes.', 'calplugin' ); ?></p>
							<label class="calplugin-field">
								<span><?php esc_html_e( 'When someone clicks an event', 'calplugin' ); ?></span>
								<select name="click_action">
									<option value="popup" <?php selected( $settings['click_action'], 'popup' ); ?>><?php esc_html_e( 'View event details in a popup', 'calplugin' ); ?></option>
									<option value="link" <?php selected( $settings['click_action'], 'link' ); ?>><?php esc_html_e( 'Go to the event button link', 'calplugin' ); ?></option>
									<option value="none" <?php selected( $settings['click_action'], 'none' ); ?>><?php esc_html_e( 'Do nothing', 'calplugin' ); ?></option>
								</select>
							</label>
							<div class="calplugin-toggles">
								<?php
								$popup_flags = array(
									'popup_type'        => __( 'Event type', 'calplugin' ),
									'popup_button'      => __( 'Button', 'calplugin' ),
									'popup_image'       => __( 'Image or video', 'calplugin' ),
									'popup_tags'        => __( 'Tags', 'calplugin' ),
									'popup_description' => __( 'Description', 'calplugin' ),
									'popup_when'        => __( 'Date and time', 'calplugin' ),
									'popup_venue'       => __( 'Venue', 'calplugin' ),
									'popup_map'         => __( 'Map', 'calplugin' ),
									'popup_host'        => __( 'Host', 'calplugin' ),
									'popup_share'       => __( 'Share', 'calplugin' ),
									'direct_linking'    => __( 'Direct links to events', 'calplugin' ),
								);
								foreach ( $popup_flags as $key => $label ) {
									self::render_toggle( $key, $settings, $label );
								}
								?>
							</div>
							<label class="calplugin-field" style="margin-top:16px;">
								<span><?php esc_html_e( 'Google Maps API key', 'calplugin' ); ?></span>
								<input class="regular-text" type="text" name="maps_api_key" value="<?php echo esc_attr( $settings['maps_api_key'] ); ?>" />
							</label>
							<p class="description"><?php esc_html_e( 'Leave the key empty to show an OpenStreetMap map.', 'calplugin' ); ?></p>
						</section>

						<section class="calplugin-panel" id="calplugin-carousel">
							<h2><?php esc_html_e( 'Carousel and slider', 'calplugin' ); ?></h2>
							<p class="calplugin-help"><?php esc_html_e( 'These options apply when the calendar uses the carousel or slider layout.', 'calplugin' ); ?></p>
							<div class="calplugin-fields">
								<label class="calplugin-field"><span><?php esc_html_e( 'Carousel rows', 'calplugin' ); ?></span><input type="number" min="1" max="4" name="carousel_rows" value="<?php echo esc_attr( (string) $settings['carousel_rows'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Carousel rows on mobile', 'calplugin' ); ?></span><input type="number" min="1" max="4" name="carousel_rows_mobile" value="<?php echo esc_attr( (string) $settings['carousel_rows_mobile'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Carousel spacing', 'calplugin' ); ?></span><input type="number" min="0" max="48" name="carousel_spacing" value="<?php echo esc_attr( (string) $settings['carousel_spacing'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Number of slides', 'calplugin' ); ?></span><input type="number" min="1" max="30" name="slider_count" value="<?php echo esc_attr( (string) $settings['slider_count'] ); ?>" /></label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Slider duration in milliseconds', 'calplugin' ); ?></span><input type="number" min="100" max="3000" name="slider_duration" value="<?php echo esc_attr( (string) $settings['slider_duration'] ); ?>" /></label>
								<label class="calplugin-field">
									<span><?php esc_html_e( 'Slider pagination', 'calplugin' ); ?></span>
									<select name="slider_pagination">
										<option value="bullets" <?php selected( $settings['slider_pagination'], 'bullets' ); ?>><?php esc_html_e( 'Bullets', 'calplugin' ); ?></option>
										<option value="none" <?php selected( $settings['slider_pagination'], 'none' ); ?>><?php esc_html_e( 'None', 'calplugin' ); ?></option>
									</select>
								</label>
								<label class="calplugin-field"><span><?php esc_html_e( 'Slider controls color', 'calplugin' ); ?></span><input type="color" name="slider_controls" value="<?php echo esc_attr( $settings['slider_controls'] ); ?>" /></label>
							</div>
							<div class="calplugin-toggles" style="margin-top:8px;">
								<?php
								self::render_toggle( 'carousel_arrows', $settings, __( 'Carousel arrows', 'calplugin' ) );
								self::render_toggle( 'carousel_pagination', $settings, __( 'Carousel dots', 'calplugin' ) );
								self::render_toggle( 'carousel_swipe', $settings, __( 'Carousel swipe', 'calplugin' ) );
								self::render_toggle( 'carousel_autoplay', $settings, __( 'Carousel auto shift', 'calplugin' ) );
								self::render_toggle( 'slider_arrows', $settings, __( 'Slider arrows', 'calplugin' ) );
								self::render_toggle( 'slider_swipe', $settings, __( 'Slider swipe', 'calplugin' ) );
								self::render_toggle( 'slider_autoplay', $settings, __( 'Slider auto shift', 'calplugin' ) );
								?>
							</div>
						</section>

						<section class="calplugin-panel" id="calplugin-language">
							<h2><?php esc_html_e( 'Language', 'calplugin' ); ?></h2>
							<label class="calplugin-field">
								<span><?php esc_html_e( 'Calendar language', 'calplugin' ); ?></span>
								<select id="calendar_language" name="calendar_language">
									<?php foreach ( CalPlugin_Strings::languages() as $code => $label ) : ?>
										<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $settings['calendar_language'], $code ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<p class="calplugin-help"><?php esc_html_e( 'Leave a wording field empty to keep the language default.', 'calplugin' ); ?></p>
							<div class="calplugin-texts">
								<?php
								$text_defaults = CalPlugin_Strings::defaults();
								$overrides     = is_array( $settings['text_overrides'] ) ? $settings['text_overrides'] : array();
								foreach ( $text_defaults as $text_key => $text_label ) {
									$current = isset( $overrides[ $text_key ] ) ? $overrides[ $text_key ] : '';
									echo '<label><span>' . esc_html( $text_label ) . '</span>';
									echo '<input type="text" name="text_overrides[' . esc_attr( $text_key ) . ']" value="' . esc_attr( $current ) . '" /></label>';
								}
								?>
							</div>
						</section>

						<section class="calplugin-panel" id="calplugin-advanced">
							<h2><?php esc_html_e( 'Advanced', 'calplugin' ); ?></h2>
							<label class="calplugin-field">
								<span><?php esc_html_e( 'Google Analytics', 'calplugin' ); ?></span>
								<input class="regular-text" type="text" id="analytics_id" name="analytics_id" value="<?php echo esc_attr( $settings['analytics_id'] ); ?>" placeholder="G-XXXXXXXX" />
							</label>
							<p class="description"><?php esc_html_e( 'Measurement ID. Leave empty to skip analytics.', 'calplugin' ); ?></p>
							<label class="calplugin-field">
								<span><?php esc_html_e( 'Custom CSS', 'calplugin' ); ?></span>
								<textarea class="large-text code" rows="6" id="custom_css" name="custom_css"><?php echo esc_textarea( $settings['custom_css'] ); ?></textarea>
							</label>
							<label class="calplugin-field">
								<span><?php esc_html_e( 'Custom JS', 'calplugin' ); ?></span>
								<textarea class="large-text code" rows="4" id="custom_js" name="custom_js"><?php echo esc_textarea( $settings['custom_js'] ); ?></textarea>
							</label>
						</section>

						<div class="calplugin-savebar">
							<?php submit_button( __( 'Save settings', 'calplugin' ), 'primary', 'submit', false ); ?>
							<span class="calplugin-help"><?php esc_html_e( 'Saves this calendar only.', 'calplugin' ); ?></span>
						</div>
					</div>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Embed help.
	 */
	public static function render_embed() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot view this page.', 'calplugin' ) );
		}
		?>
		<div class="wrap calplugin-admin">
			<h1><?php esc_html_e( 'Publish the calendar', 'calplugin' ); ?></h1>
			<p class="calplugin-lead"><?php esc_html_e( 'Put a calendar on a page in one of two ways: add the Event Calendar block and choose the calendar, or copy a shortcode and paste it into the page.', 'calplugin' ); ?></p>
			<div class="calplugin-cards">
				<?php foreach ( CalPlugin_Calendars::all() as $item ) : ?>
					<article class="calplugin-card">
						<p class="calplugin-kicker"><?php echo (string) $item['id'] === CalPlugin_Calendars::default_id() ? esc_html__( 'Default calendar', 'calplugin' ) : esc_html__( 'Calendar', 'calplugin' ); ?></p>
						<h2><?php echo esc_html( $item['name'] ); ?></h2>
						<p class="calplugin-help"><?php esc_html_e( 'Paste this shortcode into a page, post, or shortcode block.', 'calplugin' ); ?></p>
						<?php self::render_shortcode_field( (string) $item['id'], 'calplugin-embed-' . $item['id'] ); ?>
						<div class="calplugin-steps">
							<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin&calendar=' . rawurlencode( (string) $item['id'] ) ) ); ?>"><?php esc_html_e( 'See events', 'calplugin' ); ?></a>
							<?php if ( current_user_can( 'manage_options' ) ) : ?>
								<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin-settings&calendar=' . rawurlencode( (string) $item['id'] ) ) ); ?>"><?php esc_html_e( 'Change the look', 'calplugin' ); ?></a>
							<?php endif; ?>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
			<section class="calplugin-panel" style="margin-top:16px;">
				<h2><?php esc_html_e( 'Optional shortcode extras', 'calplugin' ); ?></h2>
				<p class="calplugin-help"><?php esc_html_e( 'Add a view or a title to any shortcode. The default calendar can also use [calplugin] with no id.', 'calplugin' ); ?></p>
				<ul class="calplugin-embed-list">
					<li><code>[calplugin]</code> — <?php esc_html_e( 'Shows the default calendar.', 'calplugin' ); ?></li>
					<li><code>[calplugin view="month"]</code></li>
					<li><code>[calplugin view="week"]</code></li>
					<li><code>[calplugin view="list"]</code></li>
					<li><code>[calplugin view="grid"]</code></li>
					<li><code>[calplugin view="masonry"]</code></li>
					<li><code>[calplugin view="carousel"]</code></li>
					<li><code>[calplugin view="slider"]</code></li>
					<li><code>[calplugin view="day"]</code></li>
					<li><code>[calplugin view="list" title="This season"]</code></li>
				</ul>
			</section>
		</div>
		<?php
	}

	/**
	 * Save event handler.
	 */
	public static function handle_save_event() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot manage events.', 'calplugin' ) );
		}
		check_admin_referer( 'calplugin_save_event' );

		$event_id = isset( $_POST['event_id'] ) ? (int) $_POST['event_id'] : 0;
		$input    = wp_unslash( $_POST );
		$result   = CalPlugin_Events::save_event( $input, $event_id );

		if ( is_wp_error( $result ) ) {
			$redirect = add_query_arg(
				array(
					'page'            => 'calplugin-event',
					'event_id'        => $event_id,
					'calplugin_error' => rawurlencode( $result->get_error_message() ),
				),
				admin_url( 'admin.php' )
			);
			wp_safe_redirect( $redirect );
			exit;
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => 'calplugin-event',
					'event_id'         => (int) $result,
					'calplugin_notice' => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * List actions.
	 */
	public static function handle_event_action() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot manage events.', 'calplugin' ) );
		}
		$event_id = isset( $_GET['event_id'] ) ? (int) $_GET['event_id'] : 0;
		$do       = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		check_admin_referer( 'calplugin_event_' . $event_id );

		$event = CalPlugin_Events::get_event( $event_id );
		if ( ! $event ) {
			wp_die( esc_html__( 'That event could not be found.', 'calplugin' ) );
		}

		$notice = 'updated';
		if ( 'delete' === $do ) {
			wp_delete_post( $event_id, true );
			$notice = 'deleted';
		} elseif ( 'duplicate' === $do ) {
			$new_id = CalPlugin_Events::duplicate_event( $event_id );
			if ( ! is_wp_error( $new_id ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=calplugin-event&event_id=' . (int) $new_id . '&calplugin_notice=duplicated' ) );
				exit;
			}
		} elseif ( 'hide' === $do ) {
			wp_update_post(
				array(
					'ID'          => $event_id,
					'post_status' => 'draft',
				)
			);
			$notice = 'hidden';
		} elseif ( 'show' === $do ) {
			wp_update_post(
				array(
					'ID'          => $event_id,
					'post_status' => 'publish',
				)
			);
			$notice = 'shown';
		}

		wp_safe_redirect( admin_url( 'admin.php?page=calplugin&calplugin_notice=' . $notice ) );
		exit;
	}

	/**
	 * Save an event type.
	 */
	public static function handle_save_type() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot manage events.', 'calplugin' ) );
		}
		check_admin_referer( 'calplugin_save_type' );

		$name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$color   = isset( $_POST['color'] ) ? CalPlugin_Plugin::sanitize_color( wp_unslash( $_POST['color'] ) ) : '#0f6e6b';
		$type_id = isset( $_POST['type_id'] ) ? (int) $_POST['type_id'] : 0;

		if ( '' === $name ) {
			wp_safe_redirect( admin_url( 'admin.php?page=calplugin-types' ) );
			exit;
		}

		if ( $type_id ) {
			wp_update_term( $type_id, CalPlugin_Events::TAXONOMY, array( 'name' => $name ) );
		} else {
			$created = wp_insert_term( $name, CalPlugin_Events::TAXONOMY );
			if ( ! is_wp_error( $created ) ) {
				$type_id = (int) $created['term_id'];
			}
		}
		if ( $type_id ) {
			update_term_meta( $type_id, 'calplugin_color', $color );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=calplugin-types&calplugin_notice=saved' ) );
		exit;
	}

	/**
	 * Delete an event type.
	 */
	public static function handle_delete_type() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot manage events.', 'calplugin' ) );
		}
		$type_id = isset( $_GET['type_id'] ) ? (int) $_GET['type_id'] : 0;
		check_admin_referer( 'calplugin_delete_type_' . $type_id );
		if ( $type_id ) {
			wp_delete_term( $type_id, CalPlugin_Events::TAXONOMY );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=calplugin-types&calplugin_notice=deleted' ) );
		exit;
	}

	/**
	 * Import screen.
	 */
	public static function render_import() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot import events.', 'calplugin' ) );
		}
		$notice = isset( $_GET['calplugin_notice'] ) ? sanitize_text_field( wp_unslash( $_GET['calplugin_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$error  = isset( $_GET['calplugin_error'] ) ? sanitize_text_field( wp_unslash( $_GET['calplugin_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap calplugin-admin">
			<h1><?php esc_html_e( 'Import events', 'calplugin' ); ?></h1>
			<p class="calplugin-lead"><?php esc_html_e( 'Choose the calendar first, then add events from a file or a public calendar link.', 'calplugin' ); ?></p>
			<?php if ( $notice ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>
			<?php if ( $error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Add events from a CSV file, an ICS file, or a public Google Calendar or ICS URL. A replacing import removes the events already stored on the chosen calendar.', 'calplugin' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="calplugin-form calplugin-panel">
				<input type="hidden" name="action" value="calplugin_import" />
				<?php wp_nonce_field( 'calplugin_import' ); ?>
				<p>
					<label><?php esc_html_e( 'Calendar', 'calplugin' ); ?><br />
					<select name="calendar_id">
						<?php foreach ( CalPlugin_Calendars::all() as $item ) : ?>
							<option value="<?php echo esc_attr( (string) $item['id'] ); ?>"><?php echo esc_html( $item['name'] ); ?></option>
						<?php endforeach; ?>
					</select></label>
				</p>
				<p>
					<label><?php esc_html_e( 'CSV file', 'calplugin' ); ?><br />
					<input type="file" name="csv_file" accept=".csv,text/csv" /></label>
				</p>
				<p>
					<label><?php esc_html_e( 'ICS file', 'calplugin' ); ?><br />
					<input type="file" name="ics_file" accept=".ics,text/calendar" /></label>
				</p>
				<p>
					<label><?php esc_html_e( 'Google Calendar or ICS URL', 'calplugin' ); ?><br />
					<input class="large-text" type="url" name="calendar_url" placeholder="https://calendar.google.com/calendar/ical/.../public/basic.ics" /></label>
				</p>
				<p><label><input type="checkbox" name="replace" value="1" /> <?php esc_html_e( 'Replace existing events', 'calplugin' ); ?></label></p>
				<?php submit_button( __( 'Import events', 'calplugin' ) ); ?>
			</form>
			<p><?php esc_html_e( 'CSV columns can include title, description, start, end, all day, venue, address, host, tags, type, link, and button text.', 'calplugin' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Handle an import.
	 */
	public static function handle_import() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot import events.', 'calplugin' ) );
		}
		check_admin_referer( 'calplugin_import' );
		$replace     = ! empty( $_POST['replace'] );
		$calendar_id = isset( $_POST['calendar_id'] ) ? CalPlugin_Calendars::resolve( sanitize_text_field( wp_unslash( $_POST['calendar_id'] ) ) ) : CalPlugin_Calendars::default_id();
		$result      = new WP_Error( 'calplugin_import', __( 'Choose a CSV file, an ICS file, or a calendar URL.', 'calplugin' ) );

		if ( ! empty( $_FILES['csv_file']['tmp_name'] ) && is_uploaded_file( $_FILES['csv_file']['tmp_name'] ) ) {
			$result = CalPlugin_Import::import_csv( (string) file_get_contents( $_FILES['csv_file']['tmp_name'] ), $replace, $calendar_id ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		} elseif ( ! empty( $_FILES['ics_file']['tmp_name'] ) && is_uploaded_file( $_FILES['ics_file']['tmp_name'] ) ) {
			$result = CalPlugin_Import::import_ics( (string) file_get_contents( $_FILES['ics_file']['tmp_name'] ), $replace, $calendar_id ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		} elseif ( ! empty( $_POST['calendar_url'] ) ) {
			$result = CalPlugin_Import::import_url( sanitize_text_field( wp_unslash( $_POST['calendar_url'] ) ), $replace, $calendar_id );
		}

		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=calplugin-import&calplugin_error=' . rawurlencode( $result->get_error_message() ) ) );
			exit;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=calplugin-import&calplugin_notice=' . rawurlencode( sprintf( /* translators: %d event count */ __( 'Imported %d events.', 'calplugin' ), (int) $result ) ) ) );
		exit;
	}

	/**
	 * Save settings.
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot change calendar settings.', 'calplugin' ) );
		}
		check_admin_referer( 'calplugin_save_settings' );

		$defaults = CalPlugin_Plugin::default_settings();
		$view     = isset( $_POST['default_view'] ) ? sanitize_key( wp_unslash( $_POST['default_view'] ) ) : 'month';
		if ( ! in_array( $view, CalPlugin_Plugin::views(), true ) ) {
			$view = 'month';
		}

		$start_hour = isset( $_POST['week_start_hour'] ) ? (int) $_POST['week_start_hour'] : 8;
		$end_hour   = isset( $_POST['week_end_hour'] ) ? (int) $_POST['week_end_hour'] : 20;
		$start_hour = max( 0, min( 23, $start_hour ) );
		$end_hour   = max( $start_hour + 1, min( 24, $end_hour ) );

		$settings = array(
			'widget_title'       => isset( $_POST['widget_title'] ) ? sanitize_text_field( wp_unslash( $_POST['widget_title'] ) ) : $defaults['widget_title'],
			'default_view'       => $view,
			'accent_color'       => isset( $_POST['accent_color'] ) ? CalPlugin_Plugin::sanitize_color( wp_unslash( $_POST['accent_color'] ) ) : $defaults['accent_color'],
			'week_starts_on'     => ( isset( $_POST['week_starts_on'] ) && '0' === (string) wp_unslash( $_POST['week_starts_on'] ) ) ? '0' : '1',
			'time_format'        => ( isset( $_POST['time_format'] ) && '24' === (string) wp_unslash( $_POST['time_format'] ) ) ? '24' : '12',
			'week_start_hour'    => $start_hour,
			'week_end_hour'      => $end_hour,
			'show_view_switcher' => empty( $_POST['show_view_switcher'] ) ? 0 : 1,
			'show_search'        => empty( $_POST['show_search'] ) ? 0 : 1,
			'show_filters'       => empty( $_POST['show_filters'] ) ? 0 : 1,
			'filter_type'        => empty( $_POST['filter_type'] ) ? 0 : 1,
			'filter_date'        => empty( $_POST['filter_date'] ) ? 0 : 1,
			'filter_venue'       => empty( $_POST['filter_venue'] ) ? 0 : 1,
			'filter_host'        => empty( $_POST['filter_host'] ) ? 0 : 1,
			'filter_tags'        => empty( $_POST['filter_tags'] ) ? 0 : 1,
			'filters_style'      => ( isset( $_POST['filters_style'] ) && 'popup' === $_POST['filters_style'] ) ? 'popup' : 'inline',
			'show_tags'          => empty( $_POST['show_tags'] ) ? 0 : 1,
			'show_date'          => empty( $_POST['show_date'] ) ? 0 : 1,
			'show_weekday'       => empty( $_POST['show_weekday'] ) ? 0 : 1,
			'show_button'        => empty( $_POST['show_button'] ) ? 0 : 1,
			'description_mode'   => ( isset( $_POST['description_mode'] ) && 'full' === $_POST['description_mode'] ) ? 'full' : 'short',
			'excerpt_length'     => ( isset( $_POST['excerpt_length'] ) && 'brief' === $_POST['excerpt_length'] ) ? 'brief' : 'extended',
			'widget_caption'     => isset( $_POST['widget_caption'] ) ? sanitize_text_field( wp_unslash( $_POST['widget_caption'] ) ) : '',
			'group_by'           => ( isset( $_POST['group_by'] ) && in_array( $_POST['group_by'], array( 'none', 'year', 'month', 'day' ), true ) ) ? sanitize_key( wp_unslash( $_POST['group_by'] ) ) : 'none',
			'events_per_page_mobile' => isset( $_POST['events_per_page_mobile'] ) ? max( 1, min( 48, (int) $_POST['events_per_page_mobile'] ) ) : 10,
			'rows_per_page'      => isset( $_POST['rows_per_page'] ) ? max( 1, min( 20, (int) $_POST['rows_per_page'] ) ) : 10,
			'rows_per_page_mobile' => isset( $_POST['rows_per_page_mobile'] ) ? max( 1, min( 20, (int) $_POST['rows_per_page_mobile'] ) ) : 10,
			'masonry_per_page'   => isset( $_POST['masonry_per_page'] ) ? max( 1, min( 48, (int) $_POST['masonry_per_page'] ) ) : 12,
			'masonry_per_page_mobile' => isset( $_POST['masonry_per_page_mobile'] ) ? max( 1, min( 48, (int) $_POST['masonry_per_page_mobile'] ) ) : 12,
			'calendar_width'     => isset( $_POST['calendar_width'] ) ? max( 0, min( 2400, (int) $_POST['calendar_width'] ) ) : 0,
			'theme_preset'       => ( isset( $_POST['theme_preset'] ) && in_array( $_POST['theme_preset'], array( 'light', 'outline', 'soft', 'deep', 'dark', 'dark-outline' ), true ) ) ? sanitize_key( wp_unslash( $_POST['theme_preset'] ) ) : 'light',
			'title_align'        => ( isset( $_POST['title_align'] ) && in_array( $_POST['title_align'], array( 'left', 'center', 'right' ), true ) ) ? sanitize_key( wp_unslash( $_POST['title_align'] ) ) : 'center',
			'click_action'       => ( isset( $_POST['click_action'] ) && in_array( $_POST['click_action'], array( 'popup', 'link', 'none' ), true ) ) ? sanitize_key( wp_unslash( $_POST['click_action'] ) ) : 'popup',
			'popup_type'         => empty( $_POST['popup_type'] ) ? 0 : 1,
			'popup_button'       => empty( $_POST['popup_button'] ) ? 0 : 1,
			'popup_image'        => empty( $_POST['popup_image'] ) ? 0 : 1,
			'popup_tags'         => empty( $_POST['popup_tags'] ) ? 0 : 1,
			'popup_description'  => empty( $_POST['popup_description'] ) ? 0 : 1,
			'popup_when'         => empty( $_POST['popup_when'] ) ? 0 : 1,
			'popup_venue'        => empty( $_POST['popup_venue'] ) ? 0 : 1,
			'popup_map'          => empty( $_POST['popup_map'] ) ? 0 : 1,
			'popup_host'         => empty( $_POST['popup_host'] ) ? 0 : 1,
			'popup_share'        => empty( $_POST['popup_share'] ) ? 0 : 1,
			'direct_linking'     => empty( $_POST['direct_linking'] ) ? 0 : 1,
			'show_print'         => empty( $_POST['show_print'] ) ? 0 : 1,
			'maps_api_key'       => isset( $_POST['maps_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['maps_api_key'] ) ) : '',
			'past_limit'         => isset( $_POST['past_limit'] ) ? max( 1, min( 100, (int) $_POST['past_limit'] ) ) : 10,
			'carousel_rows'      => isset( $_POST['carousel_rows'] ) ? max( 1, min( 4, (int) $_POST['carousel_rows'] ) ) : 1,
			'carousel_rows_mobile' => isset( $_POST['carousel_rows_mobile'] ) ? max( 1, min( 4, (int) $_POST['carousel_rows_mobile'] ) ) : 1,
			'carousel_spacing'   => isset( $_POST['carousel_spacing'] ) ? max( 0, min( 48, (int) $_POST['carousel_spacing'] ) ) : 20,
			'carousel_arrows'    => empty( $_POST['carousel_arrows'] ) ? 0 : 1,
			'carousel_pagination'=> empty( $_POST['carousel_pagination'] ) ? 0 : 1,
			'carousel_swipe'     => empty( $_POST['carousel_swipe'] ) ? 0 : 1,
			'carousel_autoplay'  => empty( $_POST['carousel_autoplay'] ) ? 0 : 1,
			'slider_count'       => isset( $_POST['slider_count'] ) ? max( 1, min( 30, (int) $_POST['slider_count'] ) ) : 10,
			'slider_arrows'      => empty( $_POST['slider_arrows'] ) ? 0 : 1,
			'slider_swipe'       => empty( $_POST['slider_swipe'] ) ? 0 : 1,
			'slider_pagination'  => ( isset( $_POST['slider_pagination'] ) && 'none' === $_POST['slider_pagination'] ) ? 'none' : 'bullets',
			'slider_duration'    => isset( $_POST['slider_duration'] ) ? max( 100, min( 3000, (int) $_POST['slider_duration'] ) ) : 600,
			'slider_autoplay'    => empty( $_POST['slider_autoplay'] ) ? 0 : 1,
			'slider_controls'    => isset( $_POST['slider_controls'] ) ? CalPlugin_Plugin::sanitize_color( wp_unslash( $_POST['slider_controls'] ), '#111111' ) : '#111111',
			'custom_js'          => isset( $_POST['custom_js'] ) ? wp_strip_all_tags( wp_unslash( $_POST['custom_js'] ) ) : '',
			'show_host'          => 1,
			'show_image'         => empty( $_POST['show_image'] ) ? 0 : 1,
			'show_time'          => empty( $_POST['show_time'] ) ? 0 : 1,
			'show_venue'         => empty( $_POST['show_venue'] ) ? 0 : 1,
			'show_type'          => empty( $_POST['show_type'] ) ? 0 : 1,
			'show_excerpt'       => empty( $_POST['show_excerpt'] ) ? 0 : 1,
			'show_map'           => empty( $_POST['show_map'] ) ? 0 : 1,
			'background_color'   => isset( $_POST['background_color'] ) ? CalPlugin_Plugin::sanitize_color( wp_unslash( $_POST['background_color'] ), '#ffffff' ) : $defaults['background_color'],
			'title_color'        => isset( $_POST['title_color'] ) ? CalPlugin_Plugin::sanitize_color( wp_unslash( $_POST['title_color'] ), '#111111' ) : $defaults['title_color'],
			'text_color'         => isset( $_POST['text_color'] ) ? CalPlugin_Plugin::sanitize_color( wp_unslash( $_POST['text_color'] ), '#111111' ) : $defaults['text_color'],
			'title_size'         => isset( $_POST['title_size'] ) ? max( 16, min( 48, (int) $_POST['title_size'] ) ) : 24,
			'event_spacing'      => isset( $_POST['event_spacing'] ) ? max( 0, min( 64, (int) $_POST['event_spacing'] ) ) : 32,
			'custom_css'         => isset( $_POST['custom_css'] ) ? wp_strip_all_tags( wp_unslash( $_POST['custom_css'] ) ) : '',
			'show_past'          => empty( $_POST['show_past'] ) ? 0 : 1,
			'events_per_page'    => isset( $_POST['events_per_page'] ) ? max( 1, min( 48, (int) $_POST['events_per_page'] ) ) : 10,
			'empty_message'      => isset( $_POST['empty_message'] ) ? sanitize_text_field( wp_unslash( $_POST['empty_message'] ) ) : $defaults['empty_message'],
			'button_text'        => isset( $_POST['button_text'] ) ? sanitize_text_field( wp_unslash( $_POST['button_text'] ) ) : $defaults['button_text'],
			'enable_schema'      => empty( $_POST['enable_schema'] ) ? 0 : 1,
			'enable_add_to_cal'  => empty( $_POST['enable_add_to_cal'] ) ? 0 : 1,
			'enable_share'       => empty( $_POST['enable_share'] ) ? 0 : 1,
			'visitor_local_time' => empty( $_POST['visitor_local_time'] ) ? 0 : 1,
			'show_title'         => empty( $_POST['show_title'] ) ? 0 : 1,
			'show_caption'       => empty( $_POST['show_caption'] ) ? 0 : 1,
			'show_nav'           => empty( $_POST['show_nav'] ) ? 0 : 1,
			'show_period'        => empty( $_POST['show_period'] ) ? 0 : 1,
			'show_weekdays'      => empty( $_POST['show_weekdays'] ) ? 0 : 1,
			'show_pager'         => empty( $_POST['show_pager'] ) ? 0 : 1,
			'show_group_headings'=> empty( $_POST['show_group_headings'] ) ? 0 : 1,
			'calendar_language'  => ( isset( $_POST['calendar_language'] ) && array_key_exists( sanitize_text_field( wp_unslash( $_POST['calendar_language'] ) ), CalPlugin_Strings::languages() ) ) ? sanitize_text_field( wp_unslash( $_POST['calendar_language'] ) ) : '',
			'analytics_id'       => isset( $_POST['analytics_id'] ) ? preg_replace( '/[^A-Za-z0-9\-]/', '', sanitize_text_field( wp_unslash( $_POST['analytics_id'] ) ) ) : '',
			'text_overrides'     => self::sanitize_text_overrides(),
		);

		$calendar_id = isset( $_POST['calendar_id'] ) ? CalPlugin_Calendars::resolve( sanitize_text_field( wp_unslash( $_POST['calendar_id'] ) ) ) : CalPlugin_Calendars::default_id();
		CalPlugin_Calendars::save_settings( $calendar_id, $settings );
		wp_safe_redirect( admin_url( 'admin.php?page=calplugin-settings&calendar=' . rawurlencode( $calendar_id ) . '&calplugin_notice=saved' ) );
		exit;
	}

	public static function render_calendars() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot manage calendars.', 'calplugin' ) );
		}
		$calendars = CalPlugin_Calendars::all();
		$default   = CalPlugin_Calendars::default_id();
		$created   = isset( $_GET['calendar'] ) ? preg_replace( '/\D+/', '', (string) wp_unslash( $_GET['calendar'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notice    = isset( $_GET['calplugin_notice'] ) ? sanitize_key( wp_unslash( $_GET['calplugin_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap calplugin-admin">
			<h1><?php esc_html_e( 'Calendars', 'calplugin' ); ?></h1>
			<p class="calplugin-lead"><?php esc_html_e( 'Create a calendar, add its events, change its look, then copy its shortcode onto a page.', 'calplugin' ); ?></p>
			<?php self::notice( $notice ); ?>
			<?php
			if ( 'created' === $notice && $created && isset( $calendars[ $created ] ) ) :
				?>
				<div class="calplugin-start">
					<div>
						<p class="calplugin-kicker"><?php esc_html_e( 'Ready to publish', 'calplugin' ); ?></p>
						<h2><?php echo esc_html( $calendars[ $created ]['name'] ); ?></h2>
						<p class="calplugin-help"><?php esc_html_e( 'This calendar is created. Copy the shortcode now, or add an event first.', 'calplugin' ); ?></p>
						<?php self::render_shortcode_field( $created, 'calplugin-created-shortcode' ); ?>
					</div>
					<div>
						<p class="calplugin-kicker"><?php esc_html_e( 'Next step', 'calplugin' ); ?></p>
						<div class="calplugin-steps">
							<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin-event&calendar=' . rawurlencode( $created ) ) ); ?>"><?php esc_html_e( 'Add an event', 'calplugin' ); ?></a>
							<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin-settings&calendar=' . rawurlencode( $created ) ) ); ?>"><?php esc_html_e( 'Change the look', 'calplugin' ); ?></a>
							<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin-embed' ) ); ?>"><?php esc_html_e( 'Publish', 'calplugin' ); ?></a>
						</div>
					</div>
				</div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="calplugin-form calplugin-panel calplugin-create">
				<h2><?php esc_html_e( 'Create a calendar', 'calplugin' ); ?></h2>
				<p class="calplugin-help"><?php esc_html_e( 'Give it a name. You can add events and copy the shortcode as soon as it is created.', 'calplugin' ); ?></p>
				<input type="hidden" name="action" value="calplugin_create_calendar" />
				<?php wp_nonce_field( 'calplugin_create_calendar' ); ?>
				<label class="calplugin-field">
					<span><?php esc_html_e( 'Calendar name', 'calplugin' ); ?></span>
					<input type="text" name="name" required />
				</label>
				<?php submit_button( __( 'Create calendar', 'calplugin' ), 'primary', 'submit', false ); ?>
			</form>
			<div class="calplugin-cards">
				<?php foreach ( $calendars as $item ) : ?>
					<?php $is_new = ( 'created' === $notice && (string) $item['id'] === (string) $created ); ?>
					<article class="calplugin-card <?php echo $is_new ? 'is-new' : ''; ?>">
						<div class="calplugin-card-top">
							<div>
								<p class="calplugin-kicker"><?php echo (string) $item['id'] === (string) $default ? esc_html__( 'Default calendar', 'calplugin' ) : esc_html__( 'Calendar', 'calplugin' ); ?></p>
								<h2>
									<?php echo esc_html( $item['name'] ); ?>
									<?php if ( (string) $item['id'] === (string) $default ) : ?>
										<span class="calplugin-badge"><?php esc_html_e( 'Default', 'calplugin' ); ?></span>
									<?php endif; ?>
								</h2>
							</div>
							<div class="calplugin-steps">
								<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin&calendar=' . rawurlencode( (string) $item['id'] ) ) ); ?>"><?php esc_html_e( 'Events', 'calplugin' ); ?></a>
								<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin-settings&calendar=' . rawurlencode( (string) $item['id'] ) ) ); ?>"><?php esc_html_e( 'Change the look', 'calplugin' ); ?></a>
								<?php if ( (string) $item['id'] !== (string) $default ) : ?>
									<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=calplugin_delete_calendar&calendar_id=' . rawurlencode( (string) $item['id'] ) ), 'calplugin_delete_calendar_' . $item['id'] ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this calendar? Its events will move to the default calendar.', 'calplugin' ) ); ?>');"><?php esc_html_e( 'Delete', 'calplugin' ); ?></a>
								<?php endif; ?>
							</div>
						</div>
						<?php self::render_shortcode_field( (string) $item['id'], 'calplugin-calendar-shortcode-' . $item['id'] ); ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="calplugin-rename">
							<input type="hidden" name="action" value="calplugin_rename_calendar" />
							<input type="hidden" name="calendar_id" value="<?php echo esc_attr( (string) $item['id'] ); ?>" />
							<?php wp_nonce_field( 'calplugin_rename_calendar_' . $item['id'] ); ?>
							<label class="screen-reader-text" for="calplugin-rename-<?php echo esc_attr( (string) $item['id'] ); ?>"><?php esc_html_e( 'Calendar name', 'calplugin' ); ?></label>
							<input type="text" id="calplugin-rename-<?php echo esc_attr( (string) $item['id'] ); ?>" name="name" value="<?php echo esc_attr( $item['name'] ); ?>" />
							<?php submit_button( __( 'Rename', 'calplugin' ), 'secondary', 'submit', false ); ?>
						</form>
					</article>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Create a calendar.
	 */
	public static function handle_create_calendar() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot manage calendars.', 'calplugin' ) );
		}
		check_admin_referer( 'calplugin_create_calendar' );
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$id   = CalPlugin_Calendars::create( $name );
		wp_safe_redirect( admin_url( 'admin.php?page=calplugin-calendars&calplugin_notice=created&calendar=' . rawurlencode( $id ) ) );
		exit;
	}

	/**
	 * Rename a calendar.
	 */
	public static function handle_rename_calendar() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot manage calendars.', 'calplugin' ) );
		}
		$id = isset( $_POST['calendar_id'] ) ? sanitize_text_field( wp_unslash( $_POST['calendar_id'] ) ) : '';
		check_admin_referer( 'calplugin_rename_calendar_' . $id );
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		CalPlugin_Calendars::rename( $id, $name );
		wp_safe_redirect( admin_url( 'admin.php?page=calplugin-calendars&calplugin_notice=updated' ) );
		exit;
	}

	/**
	 * Delete a calendar.
	 */
	public static function handle_delete_calendar() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot manage calendars.', 'calplugin' ) );
		}
		$id = isset( $_GET['calendar_id'] ) ? sanitize_text_field( wp_unslash( $_GET['calendar_id'] ) ) : '';
		check_admin_referer( 'calplugin_delete_calendar_' . $id );
		CalPlugin_Calendars::delete( $id );
		wp_safe_redirect( admin_url( 'admin.php?page=calplugin-calendars&calplugin_notice=deleted' ) );
		exit;
	}

	/**
	 * Sanitize edited interface strings.
	 *
	 * @return array
	 */
	private static function sanitize_text_overrides() {
		$raw = isset( $_POST['text_overrides'] ) && is_array( $_POST['text_overrides'] ) ? wp_unslash( $_POST['text_overrides'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$out = array();
		foreach ( CalPlugin_Strings::defaults() as $key => $label ) {
			if ( ! empty( $raw[ $key ] ) ) {
				$out[ $key ] = sanitize_text_field( $raw[ $key ] );
			}
		}
		return $out;
	}

	/**
	 * Venues screen.
	 */
	public static function render_venues() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot manage venues.', 'calplugin' ) );
		}
		$venues  = CalPlugin_Events::venues();
		$edit_id = isset( $_GET['venue_id'] ) ? sanitize_key( wp_unslash( $_GET['venue_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing = isset( $venues[ $edit_id ] ) ? $venues[ $edit_id ] : null;
		?>
		<div class="wrap calplugin-admin">
			<h1><?php esc_html_e( 'Venues', 'calplugin' ); ?></h1>
			<p class="calplugin-lead"><?php esc_html_e( 'Saved venues appear as suggestions when you add an event.', 'calplugin' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="calplugin-form">
				<input type="hidden" name="action" value="calplugin_save_venue" />
				<input type="hidden" name="venue_id" value="<?php echo esc_attr( $edit_id ); ?>" />
				<?php wp_nonce_field( 'calplugin_save_venue' ); ?>
				<p><label><?php esc_html_e( 'Venue name', 'calplugin' ); ?><br /><input class="regular-text" type="text" name="name" required value="<?php echo esc_attr( $editing ? $editing['name'] : '' ); ?>" /></label></p>
				<p><label><?php esc_html_e( 'Address', 'calplugin' ); ?><br /><input class="large-text" type="text" name="address" value="<?php echo esc_attr( $editing ? $editing['address'] : '' ); ?>" /></label></p>
				<?php submit_button( $editing ? __( 'Update venue', 'calplugin' ) : __( 'Add venue', 'calplugin' ) ); ?>
			</form>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Venue', 'calplugin' ); ?></th><th><?php esc_html_e( 'Address', 'calplugin' ); ?></th><th><?php esc_html_e( 'Actions', 'calplugin' ); ?></th></tr></thead>
				<tbody>
				<?php if ( ! $venues ) : ?>
					<tr><td colspan="3"><?php esc_html_e( 'No venues yet.', 'calplugin' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $venues as $id => $venue ) : ?>
					<tr>
						<td><?php echo esc_html( $venue['name'] ); ?></td>
						<td><?php echo esc_html( $venue['address'] ); ?></td>
						<td>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=calplugin-venues&venue_id=' . rawurlencode( $id ) ) ); ?>"><?php esc_html_e( 'Edit', 'calplugin' ); ?></a>
							|
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=calplugin_delete_venue&venue_id=' . rawurlencode( $id ) ), 'calplugin_delete_venue_' . $id ) ); ?>"><?php esc_html_e( 'Delete', 'calplugin' ); ?></a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Save a venue.
	 */
	public static function handle_save_venue() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot manage venues.', 'calplugin' ) );
		}
		check_admin_referer( 'calplugin_save_venue' );
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		if ( '' === $name ) {
			wp_safe_redirect( admin_url( 'admin.php?page=calplugin-venues' ) );
			exit;
		}
		$venues = CalPlugin_Events::venues();
		$id     = isset( $_POST['venue_id'] ) ? sanitize_key( wp_unslash( $_POST['venue_id'] ) ) : '';
		if ( '' === $id || ! isset( $venues[ $id ] ) ) {
			$id = sanitize_title( $name );
		}
		$venues[ $id ] = array(
			'name'    => $name,
			'address' => isset( $_POST['address'] ) ? sanitize_text_field( wp_unslash( $_POST['address'] ) ) : '',
		);
		update_option( 'calplugin_venues', $venues );
		wp_safe_redirect( admin_url( 'admin.php?page=calplugin-venues&calplugin_notice=saved' ) );
		exit;
	}

	/**
	 * Delete a venue.
	 */
	public static function handle_delete_venue() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot manage venues.', 'calplugin' ) );
		}
		$id = isset( $_GET['venue_id'] ) ? sanitize_key( wp_unslash( $_GET['venue_id'] ) ) : '';
		check_admin_referer( 'calplugin_delete_venue_' . $id );
		$venues = CalPlugin_Events::venues();
		unset( $venues[ $id ] );
		update_option( 'calplugin_venues', $venues );
		wp_safe_redirect( admin_url( 'admin.php?page=calplugin-venues&calplugin_notice=deleted' ) );
		exit;
	}

	/**
	 * Hosts screen.
	 */
	public static function render_hosts() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot manage hosts.', 'calplugin' ) );
		}
		$hosts = CalPlugin_Events::hosts();
		?>
		<div class="wrap calplugin-admin">
			<h1><?php esc_html_e( 'Hosts', 'calplugin' ); ?></h1>
			<p class="calplugin-lead"><?php esc_html_e( 'Saved hosts appear as suggestions when you add an event.', 'calplugin' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="calplugin-form">
				<input type="hidden" name="action" value="calplugin_save_host" />
				<?php wp_nonce_field( 'calplugin_save_host' ); ?>
				<p><label><?php esc_html_e( 'Host name', 'calplugin' ); ?><br /><input class="regular-text" type="text" name="name" required /></label></p>
				<?php submit_button( __( 'Add host', 'calplugin' ) ); ?>
			</form>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Host', 'calplugin' ); ?></th><th><?php esc_html_e( 'Actions', 'calplugin' ); ?></th></tr></thead>
				<tbody>
				<?php if ( ! $hosts ) : ?>
					<tr><td colspan="2"><?php esc_html_e( 'No hosts yet.', 'calplugin' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $hosts as $host_name ) : ?>
					<tr>
						<td><?php echo esc_html( $host_name ); ?></td>
						<td><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=calplugin_delete_host&host=' . rawurlencode( $host_name ) ), 'calplugin_delete_host_' . sanitize_title( $host_name ) ) ); ?>"><?php esc_html_e( 'Delete', 'calplugin' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Save a host.
	 */
	public static function handle_save_host() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot manage hosts.', 'calplugin' ) );
		}
		check_admin_referer( 'calplugin_save_host' );
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		if ( '' !== $name ) {
			$hosts = CalPlugin_Events::hosts();
			if ( ! in_array( $name, $hosts, true ) ) {
				$hosts[] = $name;
				update_option( 'calplugin_hosts', $hosts );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=calplugin-hosts&calplugin_notice=saved' ) );
		exit;
	}

	/**
	 * Delete a host.
	 */
	public static function handle_delete_host() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You cannot manage hosts.', 'calplugin' ) );
		}
		$name = isset( $_GET['host'] ) ? sanitize_text_field( wp_unslash( $_GET['host'] ) ) : '';
		check_admin_referer( 'calplugin_delete_host_' . sanitize_title( $name ) );
		$hosts = array_values( array_diff( CalPlugin_Events::hosts(), array( $name ) ) );
		update_option( 'calplugin_hosts', $hosts );
		wp_safe_redirect( admin_url( 'admin.php?page=calplugin-hosts&calplugin_notice=deleted' ) );
		exit;
	}

	/**
	 * Render a notice.
	 *
	 * @param string $notice Notice key.
	 */
	private static function notice( $notice ) {
		$messages = array(
			'saved'      => __( 'Saved.', 'calplugin' ),
			'created'    => __( 'Calendar created. Copy its shortcode onto a page, or choose it in the Event Calendar block.', 'calplugin' ),
			'deleted'    => __( 'Deleted.', 'calplugin' ),
			'hidden'     => __( 'Event hidden.', 'calplugin' ),
			'shown'      => __( 'Event is visible again.', 'calplugin' ),
			'duplicated' => __( 'Event duplicated as a hidden copy.', 'calplugin' ),
			'updated'    => __( 'Updated.', 'calplugin' ),
		);
		if ( isset( $messages[ $notice ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $messages[ $notice ] ) . '</p></div>';
		}
	}

	/**
	 * Action link with nonce.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $do Action.
	 * @param string $label Label.
	 * @param bool   $confirm Confirm before following.
	 */
	private static function action_link( $event_id, $do, $label, $confirm = false ) {
		$url = wp_nonce_url(
			admin_url( 'admin-post.php?action=calplugin_event_action&event_id=' . (int) $event_id . '&do=' . $do ),
			'calplugin_event_' . (int) $event_id
		);
		$onclick = $confirm ? ' onclick="return confirm(\'' . esc_js( __( 'Delete this event?', 'calplugin' ) ) . '\');"' : '';
		echo ' | <a href="' . esc_url( $url ) . '"' . $onclick . '>' . esc_html( $label ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Whether an event still has a current or future occurrence.
	 *
	 * @param array $event Event.
	 * @param int   $now Current timestamp.
	 * @return bool
	 */
	private static function event_is_upcoming( $event, $now ) {
		$end = strtotime( $event['end'] ? $event['end'] : $event['start'] );
		if ( $end >= $now ) {
			return true;
		}
		if ( ! in_array( $event['repeat'], array( 'daily', 'weekly', 'monthly' ), true ) ) {
			return false;
		}
		if ( empty( $event['repeat_until'] ) ) {
			return true;
		}
		return strtotime( $event['repeat_until'] . ' 23:59:59' ) >= $now;
	}

	/**
	 * Human date range for the admin list.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	private static function format_when( $event ) {
		$start = strtotime( $event['start'] );
		if ( ! $start ) {
			return '';
		}
		if ( $event['all_day'] ) {
			$label = wp_date( 'M j, Y', $start );
			if ( $event['end'] && substr( $event['end'], 0, 10 ) !== substr( $event['start'], 0, 10 ) ) {
				$label .= ' – ' . wp_date( 'M j, Y', strtotime( $event['end'] ) );
			}
			return $label . ' · ' . __( 'All day', 'calplugin' );
		}
		$label = wp_date( 'M j, Y g:i a', $start );
		if ( $event['end'] ) {
			$label .= ' – ' . wp_date( 'g:i a', strtotime( $event['end'] ) );
		}
		return $label;
	}
}
