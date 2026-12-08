<?php
/**
 * User Management for Jobus Plugin
 *
 * Defines and manages Candidate & Employer roles securely.
 * Handles safe registration and synchronization with custom post types.
 *
 * @package Jobus\Admin
 */

/**
 * Use namespace to avoid conflict
 */
namespace jobus\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Class Admin
 *
 * @package Jobus\Admin
 */
class User {

	public function __construct() {

		// Add Manage Custom User Roles
		add_action( 'init', [ $this, 'manage_user_roles' ] );

		// Ensure roles are created on activation
		register_activation_hook( __FILE__, [ $this, 'add_user_roles' ] );

		// Candidate Registration
		add_action( 'admin_post_nopriv_register_candidate', [ $this, 'candidate_registration' ] );
		add_action( 'admin_post_register_candidate', [ $this, 'candidate_registration' ] );

		// Employer Registration
		add_action( 'admin_post_nopriv_register_employer', [ $this, 'employer_registration' ] );
		add_action( 'admin_post_register_employer', [ $this, 'employer_registration' ] );

		// Restrict menu items for Candidate & Employer roles
		add_action( 'admin_menu', [ $this, 'restrict_candidate_menu' ] );
		add_action( 'admin_menu', [ $this, 'restrict_employer_menu' ] );

		// Synchronization user with custom post types
		add_action( 'user_register', [ $this, 'create_candidate_post_for_user' ] );
		add_action( 'profile_update', [ $this, 'create_candidate_post_for_user' ] );
		add_action( 'user_register', [ $this, 'create_company_post_for_user' ] );
		add_action( 'profile_update', [ $this, 'create_company_post_for_user' ] );
	}

	/**
	 * Ensure user roles are always created
	 */
	public function manage_user_roles(): void {
		$this->add_user_roles();
	}

	/**
	 * Add secure Candidate & Employer roles
	 *
	 * Both roles only get `read` + `upload_files`.
	 * No risky capabilities like `unfiltered_upload` or `edit_others_posts`.
	 */
	public function add_user_roles(): void {

		// Add custom user roles for Jobus
		add_role( 'jobus_candidate', esc_html__( 'Candidate (Jobus)', 'jobus' ), array(
			'read'                      => true,  // Only allow reading
			'upload_files'              => true, // Allow safe uploads only
		) );

		add_role( 'jobus_employer', esc_html__( 'Employer (Jobus)', 'jobus' ), array(
			'read'                      => true,  // Only allow reading
			'upload_files'              => true, // Allow safe uploads only
			'edit_posts'                => true
		) );
	}

	/**
	 * Redirect back to registration form with error message
	 */
	private function redirect_with_error( string $error_message, string $tab = 'candidate' ): void {
		$referer = wp_get_referer();
		if ( ! $referer ) {
			$referer = home_url();
		}
		// Remove any existing error params
		$referer = remove_query_arg( [ 'jobus_error', 'jobus_tab' ], $referer );
		// Add error message and tab
		$redirect_url = add_query_arg( [
			'jobus_error' => urlencode( $error_message ),
			'jobus_tab'   => $tab,
		], $referer );
		wp_redirect( esc_url_raw( $redirect_url ) );
		exit;
	}

	public function candidate_registration(): void {
		$this->process_post_registration( 'candidate' );
	}

	public function employer_registration(): void {
		$this->process_post_registration( 'employer' );
	}

	/**
	 * Process candidate or employer registration via admin-post fallback.
	 *
	 * @param string $type Registration type ('candidate' or 'employer').
	 *
	 * @return void
	 */
	private function process_post_registration( string $type ): void {
		$is_candidate = ( 'candidate' === $type );
		$nonce_field  = $is_candidate ? 'register_candidate_nonce' : 'register_employer_nonce';
		$nonce_action = $is_candidate ? 'register_candidate_action' : 'register_employer_action';
		$prefix       = $is_candidate ? 'candidate' : 'employer';
		$role         = $is_candidate ? 'jobus_candidate' : 'jobus_employer';
		$module_key   = $is_candidate ? 'enable_candidate' : 'enable_company';

		if ( empty( $_POST[ $nonce_field ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce_field ] ) ), $nonce_action ) ) {
			return;
		}

		if ( is_user_logged_in() ) {
			$this->redirect_with_error( esc_html__( 'You are already logged in.', 'jobus' ), $type );
		}

		if ( function_exists( 'jobus_unlock_themes' ) && ! jobus_unlock_themes( 'jobi', 'jobi-child' ) ) {
			$this->redirect_with_error( esc_html__( 'Registration is only available in Jobus Pro or Jobi theme.', 'jobus' ), $type );
		}

		if ( function_exists( 'jobus_opt' ) && ! jobus_opt( $module_key, true ) ) {
			$this->redirect_with_error( esc_html__( 'Registration for this account type is currently disabled.', 'jobus' ), $type );
		}

		// Get form data
		$username         = ! empty( $_POST[ "{$prefix}_username" ] ) ? sanitize_user( wp_unslash( $_POST[ "{$prefix}_username" ] ) ) : '';
		$email            = ! empty( $_POST[ "{$prefix}_email" ] ) ? sanitize_email( wp_unslash( $_POST[ "{$prefix}_email" ] ) ) : '';
		$password         = ! empty( $_POST[ "{$prefix}_pass" ] ) ? sanitize_text_field( wp_unslash( $_POST[ "{$prefix}_pass" ] ) ) : '';
		$confirm_password = ! empty( $_POST[ "{$prefix}_confirm_pass" ] ) ? sanitize_text_field( wp_unslash( $_POST[ "{$prefix}_confirm_pass" ] ) ) : '';
		$redirect_url     = ! empty( $_POST['redirect_url'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_url'] ) ) : '';

		if ( empty( $username ) || empty( $email ) || empty( $password ) ) {
			$this->redirect_with_error( esc_html__( 'Please fill in all required fields.', 'jobus' ), $type );
		}

		if ( ! is_email( $email ) ) {
			$this->redirect_with_error( esc_html__( 'Please enter a valid email address.', 'jobus' ), $type );
		}

		if ( $password !== $confirm_password ) {
			$this->redirect_with_error( esc_html__( 'Passwords do not match', 'jobus' ), $type );
		}

		if ( username_exists( $username ) || email_exists( $email ) ) {
			$this->redirect_with_error( esc_html__( 'Username or email already exists', 'jobus' ), $type );
		}

		$user_id = wp_insert_user( [
			'user_login' => $username,
			'user_pass'  => $password,
			'user_email' => $email,
			'role'       => $role, // Force safe role
		] );

		if ( is_wp_error( $user_id ) ) {
			$this->redirect_with_error( esc_html( $user_id->get_error_message() ), $type );
		}

		wp_set_current_user( $user_id );
		wp_signon( [ 'user_login' => $username, 'user_password' => $password ], is_ssl() );
		do_action( 'wp_login', $username, new \WP_User( $user_id ) );

		$default_redirect = \jobus\includes\Frontend\Dashboard::get_dashboard_page_url( $role );
		$final_redirect   = ! empty( $redirect_url ) ? wp_validate_redirect( $redirect_url, $default_redirect ) : $default_redirect;
		wp_safe_redirect( $final_redirect );
		exit;
	}

	/**
	 * Restrict certain admin menu items for users with the Candidate role.
	 */
	public function restrict_candidate_menu(): void {
		$user = wp_get_current_user();
		if ( in_array( 'jobus_candidate', (array) $user->roles ) ) {

			// Remove unnecessary menus for candidates
			remove_menu_page( 'edit.php' ); // Posts
			remove_menu_page( 'edit-comments.php' ); // Comments
			remove_menu_page( 'tools.php' ); // Tools
			remove_menu_page( 'edit.php?post_type=jobus_job' ); // Job
			remove_menu_page( 'edit.php?post_type=jobus_company' ); // Company
			remove_menu_page( 'edit.php?post_type=elementor_library' ); // Elementor Library
		}
	}

	/**
	 * Restrict certain admin menu items for users with the Employer role.
	 */
	public function restrict_employer_menu(): void {
		$user = wp_get_current_user();
		if ( in_array( 'jobus_employer', (array) $user->roles ) ) {
			// Remove unnecessary menus for employers
			remove_menu_page( 'edit.php' ); // Posts
			remove_menu_page( 'edit-comments.php' ); // Comments
			remove_menu_page( 'tools.php' ); // Tools
			remove_menu_page( 'edit.php?post_type=jobus_job' ); // Job
			remove_menu_page( 'edit.php?post_type=jobus_candidate' ); // Candidate
			remove_menu_page( 'edit.php?post_type=elementor_library' ); // Elementor Library
		}
	}

	/**
	 * Create a Candidate post for users with the 'jobus_candidate' role.
	 *
	 * @param int $user_id The user ID
	 */
	public function create_candidate_post_for_user( int $user_id ): void {

		$user = get_userdata( $user_id );
		// Only create candidate post for users with jobus_candidate role (not administrators)
		if ( ! $user || ! in_array( 'jobus_candidate', (array) $user->roles, true ) ) {
			// If user is not a candidate, delete any existing candidate post
			$existing_candidate = get_posts( [
				'post_type'   => 'jobus_candidate',
				'author'      => $user_id,
				'post_status' => 'any',
				'numberposts' => 1,
				'fields'      => 'ids',
			] );
			if ( ! empty( $existing_candidate ) ) {
				wp_delete_post( $existing_candidate[0], true );
			}
			return;
		}

		// Check if a candidate post already exists for this user
		$existing = get_posts( [
			'post_type'   => 'jobus_candidate',
			'author'      => $user_id,
			'post_status' => 'any',
			'numberposts' => 1,
		] );

		if ( empty( $existing ) ) {
			// Delete any existing company post (in case role changed from employer to candidate)
			$existing_company = get_posts( [
				'post_type'   => 'jobus_company',
				'author'      => $user_id,
				'post_status' => 'any',
				'numberposts' => 1,
				'fields'      => 'ids',
			] );
			if ( ! empty( $existing_company ) ) {
				wp_delete_post( $existing_company[0], true );
			}

			// Create a new candidate post
			$post_id = wp_insert_post( [
				'post_type'   => 'jobus_candidate',
				'post_title'  => $user->display_name,
				'post_status' => 'publish',
				'post_author' => $user_id,
			] );

			if ( ! is_wp_error( $post_id ) ) {
				// Add user ID as post-meta for extra linkage
				update_post_meta( $post_id, 'jobus_candidate_id', $user_id );

				// Allow other code to hook into this event
				do_action( 'jobus_candidate_post_created', $post_id, $user_id );
			}
		}
	}

	/**
	 * Create a Company post for users with the 'jobus_employer' role.
	 *
	 * @param int $user_id The user ID
	 */
	public function create_company_post_for_user( int $user_id ) {

		$user = get_userdata( $user_id );
		// Only create company post for users with jobus_employer role (not administrators)
		if ( ! $user || ! in_array( 'jobus_employer', (array) $user->roles, true ) ) {
			// If user is not an employer, delete any existing company post
			$existing_company = get_posts( [
				'post_type'   => 'jobus_company',
				'author'      => $user_id,
				'post_status' => 'any',
				'numberposts' => 1,
				'fields'      => 'ids',
			] );
			if ( ! empty( $existing_company ) ) {
				wp_delete_post( $existing_company[0], true );
			}
			return;
		}

		// Check if a company post already exists for this user
		$existing = get_posts( [
			'post_type'   => 'jobus_company',
			'author'      => $user_id,
			'post_status' => 'any',
			'numberposts' => 1,
		] );

		if ( empty( $existing ) ) {
			// Delete any existing candidate post (in case role changed from candidate to employer)
			$existing_candidate = get_posts( [
				'post_type'   => 'jobus_candidate',
				'author'      => $user_id,
				'post_status' => 'any',
				'numberposts' => 1,
				'fields'      => 'ids',
			] );
			if ( ! empty( $existing_candidate ) ) {
				wp_delete_post( $existing_candidate[0], true );
			}

			// Create a new company post
			$post_id = wp_insert_post( [
				'post_type'   => 'jobus_company',
				'post_title'  => $user->display_name,
				'post_status' => 'publish',
				'post_author' => $user_id,
			] );

			if ( ! is_wp_error( $post_id ) ) {
				// Add user ID as post-meta for extra linkage
				update_post_meta( $post_id, 'jobus_company_id', $user_id );

				// Allow other code to hook into this event
				do_action( 'jobus_company_post_created', $post_id, $user_id );
			}
		}
	}
}