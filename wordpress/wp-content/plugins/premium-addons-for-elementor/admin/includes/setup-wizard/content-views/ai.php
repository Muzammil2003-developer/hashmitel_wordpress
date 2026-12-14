<?php
/**
 * PA Setup Wizard Build with AI View.
 *
 * @package Setup Wizard.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PremiumAddons\Admin\Includes\MCP_Settings;
use PremiumAddons\Includes\Helper_Functions;

$pawz_ai_cards = array(
	array(
		'icon'   => '<rect x="2" y="3" width="20" height="18" rx="3"/><path d="M8 9l-3 3 3 3M16 9l3 3-3 3M13.5 7.5l-3 9"/>',
		'title'  => __( 'Create Your Own Widgets', 'premium-addons-for-elementor' ),
		'desc'   => __( 'No widget fits? AI builds a new one you can preview first.', 'premium-addons-for-elementor' ),
		'prompt' => __( 'Create a widget that shows a styled code snippet with a copy button.', 'premium-addons-for-elementor' ),
		'new'    => true,
	),
	array(
		'icon'   => '<rect x="2" y="3" width="20" height="18" rx="3"/><path d="M2 8h20M6 12h7M6 16h4M16 12h2v4h-2z"/>',
		'title'  => __( 'Build Full Pages', 'premium-addons-for-elementor' ),
		'desc'   => __( 'Describe a page and get it built with Premium Addons widgets.', 'premium-addons-for-elementor' ),
		'prompt' => __( 'Build a landing page for my bakery using Premium Addons widgets.', 'premium-addons-for-elementor' ),
	),
	array(
		'icon'   => '<path d="M3 6h18M3 12h18M3 18h12"/>',
		'title'  => __( 'Create WordPress Menus', 'premium-addons-for-elementor' ),
		'desc'   => __( 'Build menus and mega menus without leaving the chat.', 'premium-addons-for-elementor' ),
		'prompt' => __( 'Create a main menu with Home, Shop and a Services mega menu.', 'premium-addons-for-elementor' ),
	),
	array(
		'icon'   => '<rect x="3" y="3" width="8" height="8" rx="2"/><rect x="13" y="3" width="8" height="8" rx="2"/><rect x="3" y="13" width="8" height="8" rx="2"/><path d="M17 14v6M14 17h6"/>',
		'title'  => __( 'Insert Ready Templates', 'premium-addons-for-elementor' ),
		'desc'   => __( 'Pick a ready-made Premium Templates design and drop it in.', 'premium-addons-for-elementor' ),
		'prompt' => __( 'Add a Premium Templates pricing section to my Pricing page.', 'premium-addons-for-elementor' ),
	),
	array(
		'icon'   => '<rect x="2" y="4" width="8" height="12" rx="2"/><rect x="14" y="8" width="8" height="12" rx="2"/><path d="M10 10h4M12 8l2 2-2 2"/>',
		'title'  => __( 'Move Pages Between Sites', 'premium-addons-for-elementor' ),
		'desc'   => __( 'Move sections or full Elementor pages from one site to another.', 'premium-addons-for-elementor' ),
		'prompt' => __( 'Copy my About page from this site to my staging site.', 'premium-addons-for-elementor' ),
	),
	array(
		'icon'   => '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
		'title'  => __( 'Remove Unused Widgets', 'premium-addons-for-elementor' ),
		'desc'   => __( 'Scan your site and turn off widgets you never use.', 'premium-addons-for-elementor' ),
		'prompt' => __( 'Find the Premium Addons widgets I don\'t use and disable them.', 'premium-addons-for-elementor' ),
	),
);

$pawz_client_groups     = MCP_Settings::client_groups();
$pawz_group_labels      = MCP_Settings::group_labels();
$pawz_supported_clients = MCP_Settings::get_supported_clients();

// Logo slug => [ label, client keys the logo stands for ].
$pawz_shown_clients = array(
	'claude'  => array( $pawz_group_labels['claude']['label'], $pawz_client_groups['claude'] ),
	'chatgpt' => array( $pawz_group_labels['chatgpt']['label'], $pawz_client_groups['chatgpt'] ),
	'cursor'  => array( $pawz_supported_clients['cursor'], array( 'cursor' ) ),
);

$pawz_more_clients = array_diff_key( $pawz_supported_clients, array_flip( array_merge( ...array_column( $pawz_shown_clients, 1 ) ) ) );

$pawz_icon_svg = array(
	'svg'  => array(
		'class'       => true,
		'viewbox'     => true,
		'aria-hidden' => true,
	),
	'path' => array( 'd' => true ),
	'rect' => array(
		'x'      => true,
		'y'      => true,
		'width'  => true,
		'height' => true,
		'rx'     => true,
	),
);

$pawz_logo_svg = array(
	'svg'  => array(
		'viewbox' => true,
		'fill'    => true,
	),
	'path' => array(
		'd'    => true,
		'fill' => true,
	),
);
?>
	<span class="pa-welcome-msg-wrapper pa-wz-flex pa-wz-flex-d-col">
		<span class="pa-welcome-msg-primary"><?php esc_html_e( 'Build Your Site by Simply Asking AI.', 'premium-addons-for-elementor' ); ?></span>
		<span class="pa-welcome-msg-secondary">
			<?php
			printf(
				/* translators: 1: Claude link, 2: ChatGPT link. */
				esc_html__( 'Connect %1$s, %2$s or Cursor, then just describe what you want. Premium Addons does the building.', 'premium-addons-for-elementor' ),
				'<a class="pa-wz-ai-doc-link" href="' . esc_url( Helper_Functions::get_campaign_link( 'https://premiumaddons.com/docs/connect-claude-to-build-wordpress-elementor-pages/', 'claude-doc', 'wp-dash', 'wizard' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Claude', 'premium-addons-for-elementor' ) . '</a>',
				'<a class="pa-wz-ai-doc-link" href="' . esc_url( Helper_Functions::get_campaign_link( 'https://premiumaddons.com/docs/connect-chatgpt-to-wordpress-elementor-website/', 'chatgpt-doc', 'wp-dash', 'wizard' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'ChatGPT', 'premium-addons-for-elementor' ) . '</a>'
			);
			?>
		</span>
	</span>

	<div class="pa-wz-ai-cards">
		<?php foreach ( $pawz_ai_cards as $pawz_card ) : ?>
			<div class="pa-wz-ai-card" tabindex="0">
				<div class="pa-wz-ai-head pa-wz-flex pa-wz-align-items-center pa-wz-justify-content-between">
					<?php echo wp_kses( '<svg class="pa-wz-ai-icon" viewBox="0 0 24 24" aria-hidden="true">' . $pawz_card['icon'] . '</svg>', $pawz_icon_svg ); ?>
					<?php if ( ! empty( $pawz_card['new'] ) ) : ?>
						<span class="pa-wz-ai-new"><?php esc_html_e( 'NEW', 'premium-addons-for-elementor' ); ?></span>
					<?php endif; ?>
				</div>
				<h4><?php echo esc_html( $pawz_card['title'] ); ?></h4>
				<p><?php echo esc_html( $pawz_card['desc'] ); ?></p>
				<div class="pa-wz-ai-prompt pa-wz-flex pa-wz-flex-d-col">
					<span class="pa-wz-ai-prompt-label"><?php esc_html_e( 'Try asking', 'premium-addons-for-elementor' ); ?></span>
					<q><?php echo esc_html( $pawz_card['prompt'] ); ?></q>
				</div>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="pa-wz-ai-bottom pa-wz-flex pa-wz-align-items-center pa-wz-justify-content-between">
		<div class="pa-wz-ai-clients pa-wz-flex pa-wz-align-items-center">
			<?php esc_html_e( 'Works with', 'premium-addons-for-elementor' ); ?>
			<?php foreach ( $pawz_shown_clients as $pawz_logo_slug => $pawz_shown_client ) : ?>
				<span class="pa-wz-ai-logo" role="img" aria-label="<?php echo esc_attr( $pawz_shown_client[0] ); ?>">
					<?php echo wp_kses( MCP_Settings::client_logo( $pawz_logo_slug ), $pawz_logo_svg ); ?>
				</span>
			<?php endforeach; ?>
			<span class="pa-wz-ai-more" tabindex="0">
				<?php
				// translators: %d is the number of other supported AI clients.
				echo esc_html( sprintf( __( '+%d more', 'premium-addons-for-elementor' ), count( $pawz_more_clients ) ) );
				?>
				<span class="pa-wz-ai-more-tip" role="tooltip"><?php echo esc_html( implode( ', ', $pawz_more_clients ) ); ?></span>
			</span>
		</div>

		<div class="pa-wz-ai-setup pa-wz-flex pa-wz-align-items-center">
			<span class="pa-wz-ai-note">
				<?php
				printf(
					/* translators: 1: dashboard tab name, 2: demo page link. */
					wp_kses( __( '<b>Free.</b> Set it up anytime from %1$s. %2$s', 'premium-addons-for-elementor' ), array( 'b' => array() ) ),
					'<b>' . esc_html__( 'Premium Addons', 'premium-addons-for-elementor' ) . ' &rarr; ' . esc_html__( 'MCP Config & AI Abilities', 'premium-addons-for-elementor' ) . '</b>',
					'<a class="pa-wz-ai-doc-link" href="' . esc_url( Helper_Functions::get_campaign_link( 'https://premiumaddons.com/elementor-mcp-and-ai-abilities/', 'abilities-demo', 'wp-dash', 'wizard' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See real examples', 'premium-addons-for-elementor' ) . '</a>'
				);
				?>
			</span>
		</div>
	</div>
