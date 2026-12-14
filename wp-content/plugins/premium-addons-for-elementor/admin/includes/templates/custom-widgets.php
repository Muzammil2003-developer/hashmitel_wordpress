<?php
/**
 * AI Widget Builder settings tab.
 *
 * @package PremiumAddons
 */

use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Admin\Includes\Custom_Widget_Dashboard;
use PremiumAddons\Includes\CustomWidgets\Manager;
use PremiumAddons\Includes\Helper_Functions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! Admin_Helper::check_user_can( 'manage_options' ) ) {
	return;
}

$pa_custom_widgets = Manager::list_drafts();
$pa_has_widgets    = ! empty( $pa_custom_widgets );
$pa_ai_abilities   = ! empty( Admin_Helper::get_enabled_elements()['premium-ai-abilities'] );
$pa_cw_guide_url   = Helper_Functions::get_campaign_link( 'https://premiumaddons.com/docs/create-custom-elementor-widgets-with-ai/', 'ai-widget-builder-tab', 'wp-dash', 'ai-widget-builder', Admin_Helper::get_license_tier() );

foreach ( $pa_custom_widgets as $pa_index => $pa_widget ) {
	$pa_custom_widgets[ $pa_index ]['status']    = Custom_Widget_Dashboard::get_widget_status( $pa_widget );
	$pa_custom_widgets[ $pa_index ]['status_on'] = Custom_Widget_Dashboard::get_widget_status( array_merge( $pa_widget, array( 'enabled' => true ) ) )['key'];
}

$pa_cw_counts  = Custom_Widget_Dashboard::count_filters( wp_list_pluck( wp_list_pluck( $pa_custom_widgets, 'status' ), 'key' ) );
$pa_cw_filters = array(
	'all'             => __( 'All', 'premium-addons-for-elementor' ),
	'needs-attention' => __( 'Needs attention', 'premium-addons-for-elementor' ),
	'published'       => __( 'Published', 'premium-addons-for-elementor' ),
	'turned-off'      => __( 'Turned off', 'premium-addons-for-elementor' ),
);
?>
<div class="pa-section-wrap pa-custom-widgets-settings">
	<div class="pa-section-info-wrap">
		<div class="pa-section-info">
			<h4><?php esc_html_e( 'AI Widget Builder', 'premium-addons-for-elementor' ); ?></h4>
			<p><?php esc_html_e( 'Describe any widget you can imagine and your AI assistant builds it for Elementor, with no coding and unlimited possibilities. Turn a widget off to hide it from Elementor and from the pages that use it.', 'premium-addons-for-elementor' ); ?></p>
		</div>
	</div>

	<div class="pa-cw-empty" <?php echo ( $pa_has_widgets && $pa_ai_abilities ) ? 'hidden' : ''; ?>>
		<h4 class="pa-cw-empty-title">
			<?php
			if ( $pa_has_widgets && ! $pa_ai_abilities ) {
				esc_html_e( 'Turn on AI Abilities to build more widgets', 'premium-addons-for-elementor' );
			} else {
				esc_html_e( 'Build your first widget with AI', 'premium-addons-for-elementor' );
			}
			?>
		</h4>
		<p class="pa-cw-empty-text"><?php esc_html_e( "Need a widget Premium Addons doesn't have yet? Describe it to your AI assistant and it builds it for you. Preview it in Elementor, then publish it. If you can describe it, you can build it: the possibilities are unlimited.", 'premium-addons-for-elementor' ); ?></p>
		<div class="pa-cw-empty-prompt">
			<span class="pa-cw-empty-prompt-label"><?php esc_html_e( 'Try one of these:', 'premium-addons-for-elementor' ); ?></span>
			<ul class="pa-cw-empty-prompt-list">
				<?php /* translators: Example request a user can send to their AI assistant. */ ?>
				<li><?php esc_html_e( '"Create a vertical timeline with icons, dates and reveal-on-scroll animations."', 'premium-addons-for-elementor' ); ?></li>
				<?php /* translators: Example request a user can send to their AI assistant. */ ?>
				<li><?php esc_html_e( '"Make an interactive circle that shows different content for each item on hover."', 'premium-addons-for-elementor' ); ?></li>
				<?php /* translators: Example request a user can send to their AI assistant. */ ?>
				<li><?php esc_html_e( '"Build a recipe card with ingredients, cooking time and a servings selector that updates the quantities."', 'premium-addons-for-elementor' ); ?></li>
				<?php /* translators: Example request a user can send to their AI assistant. */ ?>
				<li><?php esc_html_e( '"Create an FAQ accordion with a search box that filters the questions."', 'premium-addons-for-elementor' ); ?></li>
			</ul>
		</div>
		<div class="pa-cw-empty-actions">
			<a class="pa-btn" href="#tab=ai-abilities"><?php esc_html_e( 'Set up the MCP connection', 'premium-addons-for-elementor' ); ?></a>
			<?php if ( '' !== $pa_cw_guide_url ) : ?>
				<a class="pa-cw-empty-guide" href="<?php echo esc_url( $pa_cw_guide_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'How to create custom Elementor widgets using AI and Premium Addons MCP', 'premium-addons-for-elementor' ); ?></a>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( $pa_has_widgets ) : ?>
		<div class="pa-cw-filters" role="group" aria-label="<?php esc_attr_e( 'Filter widgets', 'premium-addons-for-elementor' ); ?>">
			<?php foreach ( $pa_cw_filters as $pa_filter => $pa_filter_label ) : ?>
				<button type="button" class="pa-cw-filter" data-filter="<?php echo esc_attr( $pa_filter ); ?>" aria-pressed="<?php echo 'all' === $pa_filter ? 'true' : 'false'; ?>">
					<?php echo esc_html( $pa_filter_label ); ?>
					<span class="pa-cw-filter-count"><?php echo esc_html( $pa_cw_counts[ $pa_filter ] ); ?></span>
				</button>
			<?php endforeach; ?>
		</div>

		<ul class="pa-cw-list">
			<?php foreach ( $pa_custom_widgets as $pa_widget ) : ?>
				<li class="pa-cw-row" data-widget-id="<?php echo esc_attr( $pa_widget['id'] ); ?>" data-status="<?php echo esc_attr( $pa_widget['status']['key'] ); ?>" data-status-on="<?php echo esc_attr( $pa_widget['status_on'] ); ?>" data-test-revision="<?php echo esc_attr( $pa_widget['test_revision'] ); ?>" data-published-revision="<?php echo esc_attr( $pa_widget['published_revision'] ); ?>">
					<div class="pa-cw-main">
						<strong class="pa-cw-title"><?php echo esc_html( $pa_widget['title'] ); ?></strong>
						<span class="pa-cw-status-line"><?php echo esc_html( $pa_widget['status']['line'] ); ?></span>
					</div>

					<div class="pa-cw-meta">
						<span class="pa-cw-pill"><?php echo esc_html( $pa_widget['status']['label'] ); ?></span>

						<span class="pa-cw-usage">
							<?php if ( $pa_widget['in_use'] ) : ?>
								<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
								<?php esc_html_e( 'Used on a page', 'premium-addons-for-elementor' ); ?>
							<?php else : ?>
								<?php esc_html_e( 'Not used yet', 'premium-addons-for-elementor' ); ?>
							<?php endif; ?>
						</span>
					</div>

					<label class="switch">
						<?php /* translators: %s: custom widget title. */ ?>
						<input class="pa-custom-widget-toggle" type="checkbox" <?php checked( $pa_widget['enabled'] ); ?> aria-label="<?php echo esc_attr( sprintf( __( 'Enable %s', 'premium-addons-for-elementor' ), $pa_widget['title'] ) ); ?>">
						<span class="slider round pa-control"></span>
					</label>

					<?php /* translators: %s: custom widget title. */ ?>
					<button class="pa-custom-widget-delete" type="button" data-in-use="<?php echo $pa_widget['in_use'] ? '1' : '0'; ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Delete %s', 'premium-addons-for-elementor' ), $pa_widget['title'] ) ); ?>">
						<span class="dashicons dashicons-trash" aria-hidden="true"></span>
					</button>

					<?php if ( 'preview-failed' === $pa_widget['status']['key'] ) : ?>
						<div class="pa-cw-error">
							<code class="pa-cw-error-text"><?php echo esc_html( $pa_widget['last_error'] ); ?></code>
							<button type="button" class="pa-cw-copy-error"><?php esc_html_e( 'Copy for AI assistant', 'premium-addons-for-elementor' ); ?></button>
						</div>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>

		<p class="pa-cw-filter-empty" hidden>
			<?php esc_html_e( 'No widgets here.', 'premium-addons-for-elementor' ); ?>
			<button type="button" class="pa-cw-show-all"><?php esc_html_e( 'Show all widgets', 'premium-addons-for-elementor' ); ?></button>
		</p>
	<?php endif; ?>
</div>
