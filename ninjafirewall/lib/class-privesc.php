<?php
/*
 +=====================================================================+
 |    _   _ _        _       _____ _                        _ _        |
 |   | \ | (_)_ __  (_) __ _|  ___(_)_ __ _____      ____ _| | |       |
 |   |  \| | | '_ \ | |/ _` | |_  | | '__/ _ \ \ /\ / / _` | | |       |
 |   | |\  | | | | || | (_| |  _| | | | |  __/\ V  V / (_| | | |       |
 |   |_| \_|_|_| |_|/ |\__,_|_|   |_|_|  \___| \_/\_/ \__,_|_|_|       |
 |                |__/                                                 |
 |  (c) NinTechNet Limited ~ https://nintechnet.com/                   |
 +=====================================================================+
*/

if ( class_exists('NinjaFirewall_privesc') ) {
	return;
}


class NinjaFirewall_privesc {


	public static function user_meta( $check, $user_id, $meta_key, $meta_value, $unused ) {

		if (! defined('NF_DISABLED') ) {
			is_nfw_enabled();
		}

		$nfw_options = nfw_get_option('nfw_options');
		/**
		 * Note: "NFW_DISABLE_PRVESC2" is now deprecated. Use the corresponding
		 * firewall policy to disable it instead.
		 */
		if ( NF_DISABLED || defined('NFW_DISABLE_PRVESC2') ||
			empty( $nfw_options['disallow_privesc'] ) ) {

			return;
		}

		global $wpdb;

		if ( is_array( $meta_key ) ) {
			$meta_key = maybe_serialize( $meta_key );
		} elseif (! is_string( $meta_key ) || $meta_key === '') {
			return;
		}
		/**
		 * "current_user_can" must remain here,
		 * see https://wordpress.org/support/topic/rest-api-problem-2/page/2/#post-11789636
		 */
		$capabilities_key = '/^'. preg_quote( $wpdb->base_prefix, '/') .'([0-9]+_)?capabilities$/';

		if ( preg_match( $capabilities_key, $meta_key ) && ! current_user_can('edit_users') ) {

			if ( is_array( $meta_value ) ) {
				$meta_value = maybe_serialize( $meta_value );
			} elseif (! is_string( $meta_value ) ) {
				return;
			}

			if ( strpos( $meta_value, 's:13:"administrator"') === FALSE &&
				strpos( $meta_value, 's:6:"editor"') === FALSE &&
				strpos( $meta_value, 's:12:"shop_manager"') === FALSE &&
				strpos( $meta_value, 's:13:"bbp_keymaster"') === FALSE ) {

				return;
			}
			/**
			 * If it's a subsite in a network, check what we are supposed to do.
			 */
			if ( is_main_site() !== true && empty( $nfw_options['disallow_privesc_mu'] ) ) {
				return;
			}

			$user_info = get_userdata( $user_id );

			if ( ! $user_info || ! is_object( $user_info ) ) {
				 return;
			}

			$whoisit = '';
			$check_user = [
				'subscriber', 'contributor', 'author', 'customer', 'bbp_participant', 'bbp_spectator'
			];

			if ( ! empty( $user_info->roles ) && is_array( $user_info->roles ) ) {

				foreach( $user_info->roles as $k => $v ) {
					if ( in_array( $v, $check_user ) ) {
						$whoisit = $v;
						break;
					}
				}

			}

			if ( empty( $whoisit ) && ! empty( $user_info->roles ) ) {
				return;
			}

			if ( strlen( $meta_value ) > 200 ) {
				$meta_value = mb_substr( $meta_value, 0, 200, 'utf-8') . '...';
			}
			$subject = __('Blocked privilege escalation attempt', 'ninjafirewall');

			NinjaFirewall_log::write(
				"WordPress: $subject",
				"$meta_key: $meta_value",
				NFWLOG_CRITICAL, 0, $nfw_options, NFW_LOG_DIR .'/nfwlog'
			);

			if (! empty( $user_info->user_login ) ) {
				$username = "{$user_info->user_login}, ID: $user_id";
			} else {
				$username = '-';
			}
			/**
			 * Backtrace.
			 */
			$return  = nfw_debug_backtrace( $nfw_options );
			if (! empty( $return['nftmpfname'] ) ) {
				$attachment = $return['nftmpfname'];
			} else {
				$attachment = [];
			}
			/**
			 * Email notification.
			 */
			$subject = [];
			$content = [ home_url('/'), $username, $meta_key, $meta_value, NFW_REMOTE_ADDR,
							$_SERVER['SCRIPT_FILENAME'], $_SERVER['REQUEST_URI'],
							date_i18n('F j, Y @ H:i:s T') , $return['message'] ];
			NinjaFirewall_mail::send('privilege_escalation', $subject, $content, '', $attachment, 1 );
			/**
			 * Block the request.
			 */
			NinjaFirewall_session::delete();
			wp_die(
				'NinjaFirewall: '. __('You are not allowed to perform this task.', 'ninjafirewall'),
				'NinjaFirewall: '. __('You are not allowed to perform this task.', 'ninjafirewall'),
				$nfw_options['ret_code']
			);
		}
	}

}
// =====================================================================
// EOF
