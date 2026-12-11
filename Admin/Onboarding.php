<?php

/**
 * Onboarding Wizard for Jobus Plugin
 *
 * Provides a guided setup experience for new users after plugin activation.
 *
 * @package Jobus\Admin
 * @since   1.5.0
 */

namespace jobus\Admin;

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

/**
 * Onboarding class
 *
 * Handles the plugin onboarding wizard, including:
 * - Activation redirect
 * - Multi-step wizard UI
 * - AJAX settings save
 * - Skip setup functionality
 */
class Onboarding
{

	/**
	 * Option name for tracking onboarding completion.
	 *
	 * @var string
	 */
	const ONBOARDING_COMPLETE_OPTION = 'jobus_onboarding_complete';

	/**
	 * Transient name for activation redirect.
	 *
	 * @var string
	 */
	const ACTIVATION_REDIRECT_TRANSIENT = 'jobus_activation_redirect';

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'jobus-onboarding';

	/**
	 * Constructor.
	 *
	 * Registers all hooks for the onboarding wizard.
	 */
	public function __construct()
	{
		add_action('admin_menu', array($this, 'register_onboarding_page'));
		add_action('admin_init', array($this, 'redirect_to_onboarding'));
		add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
		add_action('current_screen', array($this, 'suppress_notices'));

		// AJAX handlers.
		add_action('wp_ajax_jobus_save_onboarding_settings', array($this, 'ajax_save_settings'));
		add_action('wp_ajax_jobus_skip_onboarding', array($this, 'ajax_skip_onboarding'));
	}

	/**
	 * Remove all admin notices on the Jobus Onboarding/Setup Wizard page.
	 *
	 * Checks both the visible submenu screen ID and the hidden alias screen ID
	 * to ensure notices are suppressed regardless of how the page is accessed.
	 *
	 * @return void
	 */
	public function suppress_notices(): void
	{
		$screen = get_current_screen();

		if ( ! $screen ) {
			return;
		}

		// Cover both: visible submenu and hidden alias (admin.php?page=jobus-onboarding).
		$onboarding_screens = array(
			'jobus_job_page_' . self::PAGE_SLUG,
			'settings_page_' . self::PAGE_SLUG,
		);

		if ( ! in_array( $screen->id, $onboarding_screens, true ) ) {
			return;
		}

		// Remove all admin notices on the Jobus onboarding page.
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
	}

	/**
	 * Register a submenu page for the onboarding wizard under Jobus menu.
	 *
	 * Adds a visible "Setup Wizard" menu item under the Jobs menu.
	 *
	 * @return void
	 */
	public function register_onboarding_page(): void
	{
		// Visible submenu under Jobs
		add_submenu_page(
			'edit.php?post_type=jobus_job', // Parent slug (Jobus Jobs menu).
			esc_html__('Setup Wizard', 'jobus'),
			esc_html__('Setup Wizard', 'jobus'),
			'manage_options',
			self::PAGE_SLUG,
			array($this, 'render_onboarding_page')
		);

		// Hidden alias so admin.php?page=jobus-onboarding also works
		add_submenu_page(
			'options.php', // hidden parent
			esc_html__('Setup Wizard', 'jobus'),
			'',
			'manage_options',
			self::PAGE_SLUG,
			array($this, 'render_onboarding_page')
		);
	}

	/**
	 * Redirect to onboarding page after plugin activation.
	 *
	 * Only redirects if:
	 * - The activation transient is set
	 * - Onboarding is not already complete
	 * - Not doing AJAX or bulk activation
	 * - User has appropriate capabilities
	 *
	 * @return void
	 */
	public function redirect_to_onboarding(): void
	{
		// Check for the activation redirect transient.
		if (!get_transient(self::ACTIVATION_REDIRECT_TRANSIENT)) {
			return;
		}

		// Delete the transient to prevent repeated redirects.
		delete_transient(self::ACTIVATION_REDIRECT_TRANSIENT);

		// Safety checks.
		if (wp_doing_ajax()) {
			return;
		}

		if (is_network_admin() || isset($_GET['activate-multi'])) {
			return;
		}

		if (!current_user_can('manage_options')) {
			return;
		}

		// Check if onboarding is already complete.
		if (get_option(self::ONBOARDING_COMPLETE_OPTION)) {
			return;
		}

		// Redirect to the onboarding page.
		wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE_SLUG));
		exit;
	}

	/**
	 * Enqueue scripts and styles for the onboarding page.
	 *
	 * Uses get_current_screen() to only load on the onboarding page.
	 *
	 * @param string $hook_suffix The current admin page hook suffix.
	 *
	 * @return void
	 */
	public function enqueue_scripts(string $hook_suffix): void
	{
		// Only load on our onboarding page.
		// For submenus under CPT, the format is: {post_type}_page_{page_slug}
		// Also check for options_page_ prefix (hidden alias)
		if ('jobus_job_page_' . self::PAGE_SLUG !== $hook_suffix && 'settings_page_' . self::PAGE_SLUG !== $hook_suffix) {
			return;
		}

		wp_enqueue_style(
			'jobus-onboarding',
			JOBUS_CSS . '/onboarding.css',
			array(),
			JOBUS_VERSION
		);

		wp_enqueue_script(
			'jobus-onboarding',
			JOBUS_JS . '/onboarding.js',
			array('jquery'),
			JOBUS_VERSION,
			true
		);

		wp_localize_script(
			'jobus-onboarding',
			'jobusOnboarding',
			array(
				'ajaxUrl' => admin_url('admin-ajax.php'),
				'saveNonce' => wp_create_nonce('jobus_save_onboarding'),
				'skipNonce' => wp_create_nonce('jobus_skip_onboarding'),
				'dashboardUrl' => admin_url('edit.php?post_type=jobus_job'),
				'settingsUrl' => $this->get_settings_url(),
				'upgradeUrl' => $this->get_upgrade_url(),
				'strings' => array(
					'saving' => esc_html__('Saving...', 'jobus'),
					'success' => esc_html__('Settings saved!', 'jobus'),
					'error' => esc_html__('An error occurred. Please try again.', 'jobus'),
				),
			)
		);
	}

	/**
	 * Render the full-screen onboarding wizard page.
	 *
	 * Outputs a clean, branded wizard removed from the standard WP admin layout.
	 *
	 * @return void
	 */
	public function render_onboarding_page(): void
	{
		// Get current settings.
		$options = get_option('jobus_opt', array());
		$enable_candidate = isset($options['enable_candidate']) ? $options['enable_candidate'] : true;
		$enable_company = isset($options['enable_company']) ? $options['enable_company'] : true;
		$color_scheme = isset($options['color_scheme']) ? $options['color_scheme'] : 'scheme_default';

		// Job configuration settings.
		$allow_guest_application = isset($options['allow_guest_application']) ? $options['allow_guest_application'] : false;
		$is_job_related_posts = isset($options['is_job_related_posts']) ? $options['is_job_related_posts'] : true;
		$job_submission_status = isset($options['job_submission_status']) ? $options['job_submission_status'] : 'publish';

		// Pro features: Candidate/Company modules and Default Job Status.
		// Matches Settings — unlocked with a Pro license or the Jobi theme.
		$has_pro_access = $this->has_pro_access();
		$upgrade_url    = $this->get_upgrade_url();
		if ( ! $has_pro_access ) {
			$enable_candidate = false;
			$enable_company   = false;
		}

		// Manually enqueue assets for standalone page (since we exit early, admin_enqueue_scripts won't help)
		wp_enqueue_style(
			'jobus-onboarding',
			JOBUS_CSS . '/onboarding.css',
			array(),
			JOBUS_VERSION
		);

		wp_enqueue_script(
			'jobus-onboarding',
			JOBUS_JS . '/onboarding.js',
			array('jquery'),
			JOBUS_VERSION,
			true
		);

		wp_localize_script(
			'jobus-onboarding',
			'jobusOnboarding',
			array(
				'ajaxUrl' => admin_url('admin-ajax.php'),
				'saveNonce' => wp_create_nonce('jobus_save_onboarding'),
				'skipNonce' => wp_create_nonce('jobus_skip_onboarding'),
				'dashboardUrl' => admin_url('edit.php?post_type=jobus_job'),
				'settingsUrl' => $this->get_settings_url(),
				'upgradeUrl' => $upgrade_url,
				'strings' => array(
					'saving' => esc_html__('Saving...', 'jobus'),
					'success' => esc_html__('Settings saved!', 'jobus'),
					'error' => esc_html__('An error occurred. Please try again.', 'jobus'),
				),
			)
		);
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>

<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php esc_html_e('Jobus Setup Wizard', 'jobus'); ?></title>
    <?php wp_print_styles('jobus-onboarding'); ?>
    <?php wp_print_scripts('jobus-onboarding'); ?>
</head>

<body class="jbs-onboarding-page<?php echo $has_pro_access ? ' jbs-premium' : ''; ?>">

    <div class="jbs-onboarding-wrapper">
        <!-- Header -->
        <div class="jbs-onboarding-header">
            <div class="jbs-logo">
                <svg width="120" height="32" viewBox="0 0 120 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <rect width="32" height="32" rx="8" fill="#31795A" />
                    <path d="M10 22V12H14V22C14 23.1 13.1 24 12 24C10.9 24 10 23.1 10 22Z" fill="white" />
                    <circle cx="12" cy="10" r="2" fill="white" />
                    <path
                        d="M18 16C18 14.9 18.9 14 20 14C21.1 14 22 14.9 22 16V22C22 23.1 21.1 24 20 24C18.9 24 18 23.1 18 22V16Z"
                        fill="white" />
                    <text x="40" y="23" font-family="system-ui, -apple-system, sans-serif" font-size="20"
                        font-weight="700" fill="#1a1a1a">Jobus</text>
                </svg>
            </div>
            <a href="<?php echo esc_url(admin_url('edit.php?post_type=jobus_job')); ?>" class="jbs-skip-link">
                <?php esc_html_e('Skip Setup', 'jobus'); ?>
            </a>
        </div>

        <!-- Progress Steps -->
        <div class="jbs-onboarding-progress">
            <div class="jbs-progress-step active" data-step="1">
                <span class="jbs-step-number">1</span>
                <span class="jbs-step-label"><?php esc_html_e('Welcome', 'jobus'); ?></span>
            </div>
            <div class="jbs-progress-line"></div>
            <div class="jbs-progress-step" data-step="2">
                <span class="jbs-step-number">2</span>
                <span class="jbs-step-label"><?php esc_html_e('General', 'jobus'); ?></span>
            </div>
            <div class="jbs-progress-line"></div>
            <div class="jbs-progress-step" data-step="3">
                <span class="jbs-step-number">3</span>
                <span class="jbs-step-label"><?php esc_html_e('Jobs', 'jobus'); ?></span>
            </div>
            <div class="jbs-progress-line"></div>
            <div class="jbs-progress-step" data-step="4">
                <span class="jbs-step-number">4</span>
                <span class="jbs-step-label"><?php esc_html_e('Ready!', 'jobus'); ?></span>
            </div>
        </div>

        <!-- Wizard Content -->
        <div class="jbs-onboarding-content">

            <!-- Step 1: Welcome -->
            <div class="jbs-step active" data-step="1">
                <div class="jbs-step-content">
                    <h1><?php esc_html_e('Welcome to Jobus! 🎉', 'jobus'); ?></h1>
                    <p class="jbs-step-description">
                        <?php esc_html_e('Thank you for choosing Jobus — the universal recruitment and job listing plugin for WordPress. Jobus works seamlessly with your active theme and Elementor to get your job board set up in minutes.', 'jobus'); ?>
                    </p>

                    <div class="jbs-features-grid">
                        <div class="jbs-feature-item<?php echo $has_pro_access ? '' : ' jbs-pro-locked'; ?>">
                            <?php if ( ! $has_pro_access ) : ?>
                            <span class="jbs-pro-badge"><?php esc_html_e('Pro', 'jobus'); ?></span>
                            <?php endif; ?>
                            <span class="feature-icon">👥</span>
                            <h3><?php esc_html_e('Candidate Profiles', 'jobus'); ?></h3>
                            <p><?php esc_html_e('Allow job seekers to create profiles, upload resumes, and apply for jobs.', 'jobus'); ?>
                            </p>
                        </div>
                        <div class="jbs-feature-item<?php echo $has_pro_access ? '' : ' jbs-pro-locked'; ?>">
                            <?php if ( ! $has_pro_access ) : ?>
                            <span class="jbs-pro-badge"><?php esc_html_e('Pro', 'jobus'); ?></span>
                            <?php endif; ?>
                            <span class="feature-icon">🏢</span>
                            <h3><?php esc_html_e('Company Listings', 'jobus'); ?></h3>
                            <p><?php esc_html_e('Employers can create company profiles and post job listings.', 'jobus'); ?>
                            </p>
                        </div>
                        <div class="jbs-feature-item">
                            <span class="feature-icon">📋</span>
                            <h3><?php esc_html_e('Job Management', 'jobus'); ?></h3>
                            <p><?php esc_html_e('Powerful job listing features with custom specifications and filters.', 'jobus'); ?>
                            </p>
                        </div>
                    </div>

                    <?php
                    $current_theme = wp_get_theme();
                    $theme_name    = $current_theme->get( 'Name' );
                    ?>
                    <div class="jbs-info-box">
                        <span class="jbs-info-icon">🎨</span>
                        <div class="jbs-info-content">
                            <strong><?php printf( esc_html__( 'Active Theme Detected: %s', 'jobus' ), esc_html( $theme_name ) ); ?></strong>
                            <p><?php esc_html_e( 'Jobus integrates seamlessly with your active theme styles, Elementor, and block layouts with zero theme lock-in.', 'jobus' ); ?></p>
                        </div>
                    </div>

                    <button type="button" class="jbs-analytics-btn jbs-analytics-btn-primary jbs-next-step">
                        <?php esc_html_e('Start Setup', 'jobus'); ?>
                        <span class="jbs-btn-arrow">→</span>
                    </button>
                </div>
            </div>

            <!-- Step 2: Configuration -->
            <div class="jbs-step" data-step="2">
                <div class="jbs-step-content">
                    <h1><?php esc_html_e('Configure Your Job Board', 'jobus'); ?></h1>
                    <p class="jbs-step-description">
                        <?php esc_html_e('Choose which features to enable and customize the appearance of your job board.', 'jobus'); ?>
                    </p>

                    <form id="jbs-onboarding-form" class="jbs-onboarding-form">
                        <?php wp_nonce_field('jobus_save_onboarding', 'jobus_onboarding_nonce'); ?>

                        <!-- Module Toggles -->
                        <div class="jbs-form-section">
                            <h2><?php esc_html_e('Core Modules', 'jobus'); ?></h2>
                            <p class="jbs-section-description">
                                <?php esc_html_e('Enable the modules you need. You can always change these later in Settings.', 'jobus'); ?>
                            </p>

                            <div class="jbs-toggle-group">
                                <label class="jbs-toggle-item<?php echo $has_pro_access ? '' : ' jbs-pro-locked'; ?>">
                                    <div class="jbs-toggle-info">
                                        <span class="jbs-toggle-icon">👤</span>
                                        <div class="jbs-toggle-text">
                                            <strong><?php esc_html_e('Candidate Module', 'jobus'); ?></strong>
                                            <span><?php esc_html_e('Allow job seekers to create profiles and apply for jobs.', 'jobus'); ?></span>
                                        </div>
                                    </div>
                                    <?php if ( ! $has_pro_access ) : ?>
                                    <span class="jbs-pro-badge"><?php esc_html_e( 'Pro', 'jobus' ); ?></span>
                                    <?php endif; ?>
                                    <div class="jbs-toggle-switch">
                                        <input type="checkbox" name="enable_candidate" id="enable_candidate" value="1"
                                            <?php checked( $enable_candidate, true ); ?>
                                            <?php disabled( ! $has_pro_access ); ?>>
                                        <span class="jbs-toggle-slider"></span>
                                    </div>
                                </label>

                                <label class="jbs-toggle-item<?php echo $has_pro_access ? '' : ' jbs-pro-locked'; ?>">
                                    <div class="jbs-toggle-info">
                                        <span class="jbs-toggle-icon">🏢</span>
                                        <div class="jbs-toggle-text">
                                            <strong><?php esc_html_e('Company Module', 'jobus'); ?></strong>
                                            <span><?php esc_html_e('Allow employers to create company profiles and post jobs.', 'jobus'); ?></span>
                                        </div>
                                    </div>
                                    <?php if ( ! $has_pro_access ) : ?>
                                    <span class="jbs-pro-badge"><?php esc_html_e( 'Pro', 'jobus' ); ?></span>
                                    <?php endif; ?>
                                    <div class="jbs-toggle-switch">
                                        <input type="checkbox" name="enable_company" id="enable_company" value="1"
                                            <?php checked( $enable_company, true ); ?>
                                            <?php disabled( ! $has_pro_access ); ?>>
                                        <span class="jbs-toggle-slider"></span>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- Color Scheme -->
                        <div class="jbs-form-section">
                            <h2><?php esc_html_e('Color Scheme', 'jobus'); ?></h2>
                            <p class="jbs-section-description">
                                <?php esc_html_e('Choose a color scheme that matches your brand.', 'jobus'); ?>
                            </p>

                            <div class="jbs-color-schemes">
                                <label class="jbs-color-scheme-item">
                                    <input type="radio" name="color_scheme" value="scheme_default"
                                        <?php checked($color_scheme, 'scheme_default'); ?>>
                                    <div class="jbs-scheme-preview scheme-default">
                                        <span class="jbs-scheme-color" style="background: #31795A;"></span>
                                        <span class="jbs-scheme-color" style="background: #D2F34C;"></span>
                                        <span class="jbs-scheme-color" style="background: #244034;"></span>
                                    </div>
                                    <span class="jbs-scheme-name"><?php esc_html_e('Default', 'jobus'); ?></span>
                                </label>

                                <label class="jbs-color-scheme-item">
                                    <input type="radio" name="color_scheme" value="scheme_lilac"
                                        <?php checked($color_scheme, 'scheme_lilac'); ?>>
                                    <div class="jbs-scheme-preview scheme-lilac">
                                        <span class="jbs-scheme-color" style="background: #7B1FA2;"></span>
                                        <span class="jbs-scheme-color" style="background: #E1BEE7;"></span>
                                        <span class="jbs-scheme-color" style="background: #6A1B9A;"></span>
                                    </div>
                                    <span class="jbs-scheme-name"><?php esc_html_e('Lilac', 'jobus'); ?></span>
                                </label>

                                <label class="jbs-color-scheme-item">
                                    <input type="radio" name="color_scheme" value="scheme_midnight"
                                        <?php checked($color_scheme, 'scheme_midnight'); ?>>
                                    <div class="jbs-scheme-preview scheme-midnight">
                                        <span class="jbs-scheme-color" style="background: #1976D2;"></span>
                                        <span class="jbs-scheme-color" style="background: #BBDEFB;"></span>
                                        <span class="jbs-scheme-color" style="background: #1565C0;"></span>
                                    </div>
                                    <span class="jbs-scheme-name"><?php esc_html_e('Midnight', 'jobus'); ?></span>
                                </label>

                                <label class="jbs-color-scheme-item">
                                    <input type="radio" name="color_scheme" value="scheme_sunset"
                                        <?php checked($color_scheme, 'scheme_sunset'); ?>>
                                    <div class="jbs-scheme-preview scheme-sunset">
                                        <span class="jbs-scheme-color" style="background: #F4511E;"></span>
                                        <span class="jbs-scheme-color" style="background: #FFCCBC;"></span>
                                        <span class="jbs-scheme-color" style="background: #D84315;"></span>
                                    </div>
                                    <span class="jbs-scheme-name"><?php esc_html_e('Sunset', 'jobus'); ?></span>
                                </label>
                            </div>
                        </div>
                    </form>

                    <div class="jbs-step-actions">
                        <button type="button" class="jbs-analytics-btn jbs-analytics-btn-secondary jbs-prev-step">
                            <span class="jbs-btn-arrow">←</span>
                            <?php esc_html_e('Back', 'jobus'); ?>
                        </button>
                        <button type="button" class="jbs-analytics-btn jbs-analytics-btn-primary jbs-next-step">
                            <?php esc_html_e('Continue', 'jobus'); ?>
                            <span class="jbs-btn-arrow">→</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Step 3: Job Configuration -->
            <div class="jbs-step" data-step="3">
                <div class="jbs-step-content">
                    <h1><?php esc_html_e('Job Configuration', 'jobus'); ?></h1>
                    <p class="jbs-step-description">
                        <?php esc_html_e('Configure how job listings behave on your site.', 'jobus'); ?>
                    </p>

                    <form id="jbs-job-config-form" class="jbs-onboarding-form">
                        <?php wp_nonce_field('jobus_save_onboarding', 'jobus_job_config_nonce'); ?>

                        <!-- Job Submission Settings -->
                        <div class="jbs-form-section">
                            <h2><?php esc_html_e('Job Submission', 'jobus'); ?></h2>
                            <p class="jbs-section-description">
                                <?php esc_html_e('Control how new job submissions are handled.', 'jobus'); ?>
                            </p>

                            <div class="jbs-select-group">
                                <label class="jbs-select-item<?php echo $has_pro_access ? '' : ' jbs-pro-locked'; ?>">
                                    <div class="jbs-select-info">
                                        <span class="jbs-select-icon">📝</span>
                                        <div class="jbs-select-text">
                                            <strong><?php esc_html_e('Default Job Status', 'jobus'); ?></strong>
                                            <span><?php esc_html_e('Status for newly submitted jobs by employers.', 'jobus'); ?></span>
                                        </div>
                                    </div>
                                    <?php if ( ! $has_pro_access ) : ?>
                                    <span class="jbs-pro-badge"><?php esc_html_e('Pro', 'jobus'); ?></span>
                                    <?php endif; ?>
                                    <select name="job_submission_status" id="job_submission_status"
                                        class="jbs-select" <?php disabled( ! $has_pro_access ); ?>>
                                        <option value="publish" <?php selected($job_submission_status, 'publish'); ?>>
                                            <?php esc_html_e('Published (Immediate)', 'jobus'); ?>
                                        </option>
                                        <option value="pending" <?php selected($job_submission_status, 'pending'); ?>>
                                            <?php esc_html_e('Pending Review', 'jobus'); ?>
                                        </option>
                                        <option value="draft" <?php selected($job_submission_status, 'draft'); ?>>
                                            <?php esc_html_e('Draft', 'jobus'); ?>
                                        </option>
                                    </select>
                                </label>
                            </div>
                        </div>

                        <!-- Job Details Settings -->
                        <div class="jbs-form-section">
                            <h2><?php esc_html_e('Job Details Page', 'jobus'); ?></h2>
                            <p class="jbs-section-description">
                                <?php esc_html_e('Configure the single job page behavior.', 'jobus'); ?>
                            </p>

                            <div class="jbs-toggle-group">
                                <label class="jbs-toggle-item">
                                    <div class="jbs-toggle-info">
                                        <span class="jbs-toggle-icon">👤</span>
                                        <div class="jbs-toggle-text">
                                            <strong><?php esc_html_e('Allow Guest Applications', 'jobus'); ?></strong>
                                            <span><?php esc_html_e('Allow visitors to apply for jobs without logging in.', 'jobus'); ?></span>
                                        </div>
                                    </div>
                                    <div class="jbs-toggle-switch">
                                        <input type="checkbox" name="allow_guest_application"
                                            id="allow_guest_application" value="1"
                                            <?php checked($allow_guest_application, true); ?>>
                                        <span class="jbs-toggle-slider"></span>
                                    </div>
                                </label>

                                <label class="jbs-toggle-item">
                                    <div class="jbs-toggle-info">
                                        <span class="jbs-toggle-icon">🔗</span>
                                        <div class="jbs-toggle-text">
                                            <strong><?php esc_html_e('Display Related Jobs', 'jobus'); ?></strong>
                                            <span><?php esc_html_e('Show similar job listings below the job details.', 'jobus'); ?></span>
                                        </div>
                                    </div>
                                    <div class="jbs-toggle-switch">
                                        <input type="checkbox" name="is_job_related_posts" id="is_job_related_posts"
                                            value="1" <?php checked($is_job_related_posts, true); ?>>
                                        <span class="jbs-toggle-slider"></span>
                                    </div>
                                </label>

                                <label class="jbs-toggle-item">
                                    <div class="jbs-toggle-info">
                                        <span class="jbs-toggle-icon">🚀</span>
                                        <div class="jbs-toggle-text">
                                            <strong><?php esc_html_e('Import Sample Jobs & Content (Recommended)', 'jobus'); ?></strong>
                                            <span><?php esc_html_e('Pre-populate your portal with sample jobs, categories, and companies so your archives are ready to explore immediately.', 'jobus'); ?></span>
                                        </div>
                                    </div>
                                    <div class="jbs-toggle-switch">
                                        <input type="checkbox" name="import_sample_data" id="import_sample_data" value="1" checked>
                                        <span class="jbs-toggle-slider"></span>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- Job Specifications Notice -->
                        <div class="jbs-form-section">
                            <h2><?php esc_html_e('Job Specifications', 'jobus'); ?></h2>
                            <div class="jbs-info-box">
                                <span class="jbs-info-icon">💡</span>
                                <div class="jbs-info-content">
                                    <strong><?php esc_html_e('Advanced Configuration', 'jobus'); ?></strong>
                                    <p><?php esc_html_e('Job specifications (salary, experience, job type, etc.) can be configured in the full Settings panel after completing this wizard.', 'jobus'); ?>
                                    </p>
                                    <a href="<?php echo esc_url($this->get_settings_url('#tab=job-options/job-specifications')); ?>"
                                        target="_blank" class="jbs-info-link">
                                        <?php esc_html_e('View Job Specifications Settings →', 'jobus'); ?>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>

                    <div class="jbs-step-actions">
                        <button type="button" class="jbs-analytics-btn jbs-analytics-btn-secondary jbs-prev-step">
                            <span class="jbs-btn-arrow">←</span>
                            <?php esc_html_e('Back', 'jobus'); ?>
                        </button>
                        <button type="button" class="jbs-analytics-btn jbs-analytics-btn-primary jbs-save-continue">
                            <?php esc_html_e('Save & Finish', 'jobus'); ?>
                            <span class="jbs-btn-arrow">→</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Step 4: Success -->
            <div class="jbs-step" data-step="4">
                <div class="jbs-step-content jbs-step-success">
                    <div class="jbs-success-icon">
                        <svg width="80" height="80" viewBox="0 0 80 80" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <circle cx="40" cy="40" r="40" fill="#31795A" />
                            <path d="M56 28L34 50L24 40" stroke="white" stroke-width="5" stroke-linecap="round"
                                stroke-linejoin="round" />
                        </svg>
                    </div>
                    <h1><?php esc_html_e('You\'re All Set!', 'jobus'); ?></h1>
                    <p class="jbs-step-description">
                        <?php esc_html_e('Congratulations! Your job board is ready to go. Here\'s what you can do next:', 'jobus'); ?>
                    </p>

                    <div class="jbs-next-steps">
                        <?php
                        $created_pages = get_option( 'jobus_pages', [] );
                        $archive_page_id = ! empty( $created_pages['job_archive'] ) ? $created_pages['job_archive'] : 0;
                        $archive_url = $archive_page_id ? get_permalink( $archive_page_id ) : home_url( '/jobus-job-archive/' );
                        ?>
                        <a href="<?php echo esc_url( $archive_url ); ?>" target="_blank" rel="noopener noreferrer" class="jbs-next-step-item">
                            <span class="jbs-step-icon">🌐</span>
                            <div class="jbs-step-info">
                                <strong><?php esc_html_e('View Live Job Board', 'jobus'); ?></strong>
                                <span><?php esc_html_e('See your public job listings archive in action.', 'jobus'); ?></span>
                            </div>
                        </a>

                        <a href="<?php echo esc_url(admin_url('post-new.php?post_type=jobus_job')); ?>"
                            class="jbs-next-step-item">
                            <span class="jbs-step-icon">➕</span>
                            <div class="jbs-step-info">
                                <strong><?php esc_html_e('Add Your First Job', 'jobus'); ?></strong>
                                <span><?php esc_html_e('Create a job listing to get started.', 'jobus'); ?></span>
                            </div>
                        </a>

                        <a href="<?php echo esc_url($this->get_settings_url()); ?>"
                            class="jbs-next-step-item">
                            <span class="jbs-step-icon">⚙️</span>
                            <div class="jbs-step-info">
                                <strong><?php esc_html_e('Configure Settings', 'jobus'); ?></strong>
                                <span><?php esc_html_e('Fine-tune job specifications and other options.', 'jobus'); ?></span>
                            </div>
                        </a>

                        <a href="https://helpdesk.spiderthemes.net/docs/jobus-wordpress-plugin/" target="_blank"
                            rel="noopener noreferrer" class="jbs-next-step-item">
                            <span class="jbs-step-icon">📚</span>
                            <div class="jbs-step-info">
                                <strong><?php esc_html_e('Read Documentation', 'jobus'); ?></strong>
                                <span><?php esc_html_e('Learn how to make the most of Jobus.', 'jobus'); ?></span>
                            </div>
                        </a>
                    </div>

                    <a href="<?php echo esc_url(admin_url('edit.php?post_type=jobus_job')); ?>"
                        class="jbs-analytics-btn jbs-analytics-btn-primary jbs-finish-setup">
                        <?php esc_html_e('Go to Dashboard', 'jobus'); ?>
                        <span class="jbs-btn-arrow">→</span>
                    </a>
                </div>
            </div>

        </div>

        <!-- Footer -->
        <div class="jbs-onboarding-footer">
            <p>
                <?php
						printf(
							/* translators: %s: Spider-Themes link */
							esc_html__('Jobus by %s', 'jobus'),
							'<a href="https://developer.developer.developer" target="_blank" rel="noopener">Spider-Themes</a>'
						);
						?>
            </p>
        </div>

    </div>

    <?php if ( ! $has_pro_access ) : ?>
    <div class="jbs-pro-modal" id="jbs-pro-modal" hidden>
        <div class="jbs-pro-modal-backdrop" data-jbs-pro-modal-close></div>
        <div class="jbs-pro-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="jbs-pro-modal-title">
            <h3 id="jbs-pro-modal-title"><?php esc_html_e('Pro Feature', 'jobus'); ?></h3>
            <p><?php esc_html_e('This is a Pro feature. Upgrade to Jobus Pro to unlock candidate profiles, company listings, and advanced job settings.', 'jobus'); ?></p>
            <div class="jbs-pro-modal-actions">
                <button type="button" class="jbs-analytics-btn jbs-analytics-btn-secondary" data-jbs-pro-modal-close>
                    <?php esc_html_e('Close', 'jobus'); ?>
                </button>
                <a href="<?php echo esc_url( $upgrade_url ); ?>" class="jbs-analytics-btn jbs-analytics-btn-primary">
                    <?php esc_html_e('Upgrade to Pro', 'jobus'); ?>
                    <span class="jbs-btn-arrow">→</span>
                </a>
            </div>
        </div>
    </div>
    <?php endif; ?>

</body>

</html>
<?php
		exit; // Prevent WordPress from adding additional output.
	}

	/**
	 * AJAX handler for saving onboarding settings.
	 *
	 * Saves the module toggles and color scheme, then marks onboarding complete.
	 *
	 * @return void
	 */
	public function ajax_save_settings(): void
	{
		// Verify nonce.
		if (!check_ajax_referer('jobus_save_onboarding', 'nonce', false)) {
			wp_send_json_error(
				array('message' => esc_html__('Security check failed.', 'jobus')),
				403
			);
		}

		// Check capabilities.
		if (!current_user_can('manage_options')) {
			wp_send_json_error(
				array('message' => esc_html__('You do not have permission to perform this action.', 'jobus')),
				403
			);
		}

		// Get current options.
		$options = get_option('jobus_opt', array());

		$has_pro_access = $this->has_pro_access();

		// Candidate and Company modules are Pro-only.
		if ( $has_pro_access ) {
			$options['enable_candidate'] = isset($_POST['enable_candidate']) && '1' === sanitize_text_field(wp_unslash($_POST['enable_candidate']));
			$options['enable_company'] = isset($_POST['enable_company']) && '1' === sanitize_text_field(wp_unslash($_POST['enable_company']));
		} else {
			$options['enable_candidate'] = false;
			$options['enable_company']   = false;
		}

		// Validate color scheme.
		$valid_schemes = array('scheme_default', 'scheme_lilac', 'scheme_midnight', 'scheme_sunset');
		$color_scheme = isset($_POST['color_scheme']) ? sanitize_text_field(wp_unslash($_POST['color_scheme'])) : 'scheme_default';
		$options['color_scheme'] = in_array($color_scheme, $valid_schemes, true) ? $color_scheme : 'scheme_default';

		// Job configuration settings. Default Job Status is Pro-only.
		if ( $has_pro_access ) {
			$valid_statuses = array('publish', 'pending', 'draft');
			$job_status = isset($_POST['job_submission_status']) ? sanitize_text_field(wp_unslash($_POST['job_submission_status'])) : 'publish';
			$options['job_submission_status'] = in_array($job_status, $valid_statuses, true) ? $job_status : 'publish';
		}

		$options['allow_guest_application'] = isset($_POST['allow_guest_application']) && '1' === sanitize_text_field(wp_unslash($_POST['allow_guest_application']));
		$options['is_job_related_posts'] = isset($_POST['is_job_related_posts']) && '1' === sanitize_text_field(wp_unslash($_POST['is_job_related_posts']));

		// Save options.
		update_option('jobus_opt', $options);

		// Import sample demo content if selected
		if (!empty($_POST['import_sample_data'])) {
			Demo_Importer::import_sample_data();
		}

		// Mark onboarding as complete.
		update_option(self::ONBOARDING_COMPLETE_OPTION, '1');

		wp_send_json_success(
			array(
				'message' => esc_html__('Settings saved successfully!', 'jobus'),
				'redirectUrl' => admin_url('edit.php?post_type=jobus_job'),
			)
		);
	}

	/**
	 * AJAX handler for skipping onboarding.
	 *
	 * Marks onboarding as complete without saving any settings.
	 *
	 * @return void
	 */
	public function ajax_skip_onboarding(): void
	{
		// Verify nonce.
		if (!check_ajax_referer('jobus_skip_onboarding', 'nonce', false)) {
			wp_send_json_error(
				array('message' => esc_html__('Security check failed.', 'jobus')),
				403
			);
		}

		// Check capabilities.
		if (!current_user_can('manage_options')) {
			wp_send_json_error(
				array('message' => esc_html__('You do not have permission to perform this action.', 'jobus')),
				403
			);
		}

		// Mark onboarding as complete.
		update_option(self::ONBOARDING_COMPLETE_OPTION, '1');

		wp_send_json_success(
			array(
				'message' => esc_html__('Setup skipped.', 'jobus'),
				'redirectUrl' => admin_url('edit.php?post_type=jobus_job'),
			)
		);
	}

	/**
	 * Whether Pro features should be unlocked in the wizard.
	 *
	 * Matches Settings: a Pro license or the Jobi theme unlocks Candidate,
	 * Company, and other premium options.
	 *
	 * @return bool
	 */
	private function has_pro_access(): bool
	{
		$is_premium = function_exists('jobus_is_premium') && jobus_is_premium();
		$is_jobi    = in_array(strtolower(get_template()), array('jobi', 'jobi-child'), true);

		return $is_premium || $is_jobi;
	}

	/**
	 * Pricing / upgrade URL for Pro-locked wizard options.
	 *
	 * @return string
	 */
	private function get_upgrade_url(): string
	{
		if (function_exists('jobus_fs') && jobus_fs()) {
			return jobus_fs()->get_upgrade_url();
		}

		return admin_url('admin.php?page=jobus-pricing');
	}

	/**
	 * Get the Jobus settings URL, falling back to Freemius activation when pending.
	 *
	 * @param string $hash Optional URL fragment.
	 * @return string
	 */
	private function get_settings_url( string $hash = '' ): string
	{
		if ( function_exists( 'jobus_fs' ) && jobus_fs() && jobus_fs()->is_activation_mode() ) {
			return jobus_fs()->get_activation_url();
		}

		return admin_url( 'edit.php?post_type=jobus_job&page=jobus-settings' . $hash );
	}
}
