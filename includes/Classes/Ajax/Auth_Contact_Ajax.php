<?php
/**
 * Authentication, contact form, and diagnostic email AJAX handlers.
 *
 * @package Jobus
 */

namespace jobus\includes\Classes\Ajax;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

trait Auth_Contact_Ajax {
	/**
	 * Send contact email.
	 *
	 * @return void
	 */
	public function ajax_send_contact_email(): void {

		// Check nonce for security
		if ( ! check_ajax_referer( 'jobus_candidate_contact_mail_form', 'security', false ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Nonce verification failed.', 'jobus' ) ] );
			wp_die();
		}

		// Get candidate ID
		$candidate_id = ! empty( $_POST['candidate_id'] ) ? intval( $_POST['candidate_id'] ) : '';

		// Retrieve candidate email
		$meta           = get_post_meta( $candidate_id, 'jobus_meta_candidate_options', true );
		$candidate_mail = ! empty( $meta['candidate_mail'] ) ? sanitize_email( $meta['candidate_mail'] ) : '';

		// Sanitize and get form data
		$sender_name    = ! empty( $_POST['sender_name'] ) ? sanitize_text_field( wp_unslash( $_POST['sender_name'] ) ) : '';
		$sender_email   = ! empty( $_POST['sender_email'] ) ? sanitize_email( wp_unslash( $_POST['sender_email'] ) ) : '';
		$sender_subject = ! empty( $_POST['sender_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['sender_subject'] ) ) : '';
		$message        = ! empty( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';

		// Validate required fields
		if ( empty( $sender_name ) || empty( $sender_email ) || empty( $message ) || empty( $candidate_mail ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Please fill in all required fields.', 'jobus' ) ] );
			wp_die();
		}

		// Set email subject
		$subject   = ! empty( $sender_subject ) ? $sender_subject : esc_html__( 'New Message', 'jobus' );
		$headers[] = "From: $sender_name <$sender_email>";
		$headers[] = "Reply-To: $sender_email";

		// Send email
		$success = \jobus\includes\Classes\Emails\Mailer::send( (string) $candidate_mail, (string) $subject, (string) $message, $headers );

		if ( $success ) {
			wp_send_json_success( esc_html__( 'Your message has been sent successfully!', 'jobus' ) ); // This will be displayed in green
		} else {
			wp_send_json_error( esc_html__( 'There was a problem sending your message. Please try again.', 'jobus' ) ); // This will be displayed in red
		}

		wp_die(); // Always terminate AJAX calls
	}


	/**


	/**
	 * Handle candidate registration via AJAX.
	 */
	public function ajax_register_candidate(): void {
		$this->process_ajax_registration( 'candidate' );
	}

	/**
	 * Handle employer registration via AJAX.
	 */
	public function ajax_register_employer(): void {
		$this->process_ajax_registration( 'employer' );
	}

	/**
	 * Process candidate or employer registration via AJAX.
	 *
	 * @param string $type Registration type ('candidate' or 'employer').
	 *
	 * @return void
	 */
	private function process_ajax_registration( string $type ): void {
		$is_candidate = ( 'candidate' === $type );
		$nonce_action = $is_candidate ? 'register_candidate_action' : 'register_employer_action';
		$prefix       = $is_candidate ? 'candidate' : 'employer';
		$role         = $is_candidate ? 'jobus_candidate' : 'jobus_employer';
		$module_key   = $is_candidate ? 'enable_candidate' : 'enable_company';

		check_ajax_referer( $nonce_action, 'nonce' );

		if ( is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => esc_html__( 'You are already logged in.', 'jobus' ) ] );
		}

		if ( function_exists( 'jobus_unlock_themes' ) && ! jobus_unlock_themes( 'jobi', 'jobi-child' ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Registration is only available in Jobus Pro or Jobi theme.', 'jobus' ) ] );
		}

		if ( function_exists( 'jobus_opt' ) && ! jobus_opt( $module_key, true ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Registration for this account type is currently disabled.', 'jobus' ) ] );
		}

		$username         = ! empty( $_POST[ "{$prefix}_username" ] ) ? sanitize_user( wp_unslash( $_POST[ "{$prefix}_username" ] ) ) : '';
		$email            = ! empty( $_POST[ "{$prefix}_email" ] ) ? sanitize_email( wp_unslash( $_POST[ "{$prefix}_email" ] ) ) : '';
		$password         = ! empty( $_POST[ "{$prefix}_pass" ] ) ? sanitize_text_field( wp_unslash( $_POST[ "{$prefix}_pass" ] ) ) : '';
		$confirm_password = ! empty( $_POST[ "{$prefix}_confirm_pass" ] ) ? sanitize_text_field( wp_unslash( $_POST[ "{$prefix}_confirm_pass" ] ) ) : '';

		if ( empty( $username ) || empty( $email ) || empty( $password ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Please fill in all required fields.', 'jobus' ) ] );
		}

		if ( ! is_email( $email ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Please enter a valid email address.', 'jobus' ) ] );
		}

		if ( $password !== $confirm_password ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Passwords do not match.', 'jobus' ) ] );
		}

		if ( username_exists( $username ) || email_exists( $email ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Username or email already exists.', 'jobus' ) ] );
		}

		$user_id = wp_insert_user( [
			'user_login' => $username,
			'user_pass'  => $password,
			'user_email' => $email,
			'role'       => $role,
		] );

		if ( is_wp_error( $user_id ) ) {
			wp_send_json_error( [ 'message' => $user_id->get_error_message() ] );
		}

		wp_set_current_user( $user_id );
		wp_signon( [
			'user_login'    => $username,
			'user_password' => $password,
		], is_ssl() );
		do_action( 'wp_login', $username, new \WP_User( $user_id ) );

		$default_redirect       = \jobus\includes\Frontend\Dashboard::get_dashboard_page_url( $role );
		$redirect_url_from_form = ! empty( $_POST['redirect_url'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_url'] ) ) : '';
		$redirect_url           = ( ! empty( $redirect_url_from_form ) && home_url( '/' ) !== $redirect_url_from_form )
			? wp_validate_redirect( $redirect_url_from_form, $default_redirect )
			: $default_redirect;

		wp_send_json_success( [
			'message'      => esc_html__( 'Registration successful! Redirecting to dashboard...', 'jobus' ),
			'redirect_url' => $redirect_url,
		] );
	}

	/**
	 * AJAX Handler for sending a branded test email from settings.
	 *
	 * @return void
	 */
	public function ajax_send_test_email(): void {
		if ( ! check_ajax_referer( 'jobus_send_test_email_nonce', 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Security check failed.', 'jobus' ) ], 403 );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Unauthorized user.', 'jobus' ) ], 403 );
		}

		$recipient = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $recipient ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Please provide a valid email address.', 'jobus' ) ] );
		}

		$subject = sprintf(
			/* translators: %s: site name */
			esc_html__( '[%s] Jobus Test Email Notification', 'jobus' ),
			get_bloginfo( 'name' )
		);

		$message = sprintf(
			'<p>%s</p><p>%s</p><p><strong>%s:</strong> %s<br><strong>%s:</strong> %s</p>',
			esc_html__( 'Hello!', 'jobus' ),
			esc_html__( 'This is a test email sent from Jobus Email Template Settings to confirm that your email delivery and branded HTML templates are working properly.', 'jobus' ),
			esc_html__( 'Sent To', 'jobus' ),
			esc_html( $recipient ),
			esc_html__( 'Timestamp', 'jobus' ),
			esc_html( current_time( 'mysql' ) )
		);

		$sent = \jobus\includes\Classes\Emails\Mailer::send( $recipient, $subject, $message );

		if ( $sent ) {
			wp_send_json_success( [
				'message' => sprintf(
					/* translators: %s: recipient email */
					esc_html__( 'Test email successfully sent to %s! Please check your inbox.', 'jobus' ),
					esc_html( $recipient )
				),
			] );
		} else {
			wp_send_json_error( [
				'message' => esc_html__( 'Failed to send test email. Please check your WordPress mail / SMTP configuration.', 'jobus' ),
			] );
		}
	}
}
