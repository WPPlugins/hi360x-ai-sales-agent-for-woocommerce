<?php
/**
 * Desinstalación: elimina los ajustes del plugin.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'hi360x_agent_widget_settings' );
