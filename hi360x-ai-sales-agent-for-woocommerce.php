<?php
/**
 * Plugin Name:       Hi360x AI Sales Agent for WooCommerce
 * Plugin URI:        https://hi360x.us
 * Description:       Add a Hi360x AI sales agent to your WooCommerce store: live chat that answers from your real catalog and stock, builds the cart, and sends shoppers to checkout.
 * Version:           0.3.3
 * Author:            360 Technologies USA LLC
 * Author URI:        https://360techusa.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hi360x-ai-sales-agent-for-woocommerce
 * Domain Path:       /languages
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HI360X_WIDGET_VERSION', '0.3.3' );
define( 'HI360X_WIDGET_OPTION', 'hi360x_agent_widget_settings' );
define( 'HI360X_WIDGET_SCRIPT_URL', 'https://api.hi360x.us/javascripts/widget-embed.js' );

/**
 * Valores por defecto.
 */
function hi360x_widget_defaults() {
	return array(
		'enabled'          => 0,
		'widget_id'        => '',
		'token'            => '',
		'exclude_checkout' => 1,
		'exclude_cart'     => 0,
		'exclude_account'  => 0,
		'hide_for_admins'  => 0,
		'api_key'          => '',
	);
}

function hi360x_widget_settings() {
	$settings = get_option( HI360X_WIDGET_OPTION, array() );
	if ( ! is_array( $settings ) ) {
		$settings = array();
	}
	return array_merge( hi360x_widget_defaults(), $settings );
}

register_activation_hook(
	__FILE__,
	function () {
		if ( false === get_option( HI360X_WIDGET_OPTION, false ) ) {
			add_option( HI360X_WIDGET_OPTION, hi360x_widget_defaults() );
		}
	}
);

/**
 * Extrae Widget ID y token si el usuario pega el snippet completo
 * en cualquiera de los dos campos. Así el onboarding acepta tanto
 * los valores sueltos como el código copiado de Hi360x.
 */
function hi360x_widget_extract_from_snippet( $value, $attribute ) {
	if ( preg_match( '/' . preg_quote( $attribute, '/' ) . '\s*=\s*["\']([^"\']+)["\']/i', (string) $value, $matches ) ) {
		return trim( $matches[1] );
	}
	return trim( (string) $value );
}

add_action(
	'admin_menu',
	function () {
		add_options_page(
			__( 'Hi360x Agent Widget', 'hi360x-ai-sales-agent-for-woocommerce' ),
			__( 'Hi360x Agent', 'hi360x-ai-sales-agent-for-woocommerce' ),
			'manage_options',
			'hi360x-ai-sales-agent-for-woocommerce',
			'hi360x_widget_settings_page'
		);
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'hi360x_widget_group',
			HI360X_WIDGET_OPTION,
			array(
				'type'              => 'array',
				'capability'        => 'manage_options',
				'sanitize_callback' => 'hi360x_widget_sanitize',
				'default'           => hi360x_widget_defaults(),
			)
		);
	}
);

function hi360x_widget_sanitize( $input ) {
	// Solo administradores pueden guardar ajustes. El formulario se envía a
	// options.php con el nonce de settings_fields(); esta comprobación de
	// capacidad es la segunda barrera antes de procesar cualquier dato.
	if ( ! current_user_can( 'manage_options' ) ) {
		return hi360x_widget_settings();
	}

	$output = hi360x_widget_defaults();

	if ( ! is_array( $input ) ) {
		return $output;
	}

	$output['enabled']          = empty( $input['enabled'] ) ? 0 : 1;
	$output['exclude_checkout'] = empty( $input['exclude_checkout'] ) ? 0 : 1;
	$output['exclude_cart']     = empty( $input['exclude_cart'] ) ? 0 : 1;
	$output['exclude_account']  = empty( $input['exclude_account'] ) ? 0 : 1;
	$output['hide_for_admins']  = empty( $input['hide_for_admins'] ) ? 0 : 1;

	$widget_id = isset( $input['widget_id'] ) ? hi360x_widget_extract_from_snippet( $input['widget_id'], 'data-widget' ) : '';
	$token     = isset( $input['token'] ) ? hi360x_widget_extract_from_snippet( $input['token'], 'data-token' ) : '';

	// Si pegaron el snippet completo en el campo Widget ID, rescatar también el token.
	if ( '' === $token && isset( $input['widget_id'] ) ) {
		$maybe_token = hi360x_widget_extract_from_snippet( $input['widget_id'], 'data-token' );
		if ( $maybe_token !== trim( (string) $input['widget_id'] ) ) {
			$token = $maybe_token;
		}
	}

	$widget_id = sanitize_text_field( $widget_id );
	$token     = sanitize_text_field( $token );

	if ( '' !== $widget_id && ! preg_match( '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $widget_id ) ) {
		add_settings_error(
			HI360X_WIDGET_OPTION,
			'hi360x_invalid_widget_id',
			__( 'El Widget ID no tiene el formato esperado (UUID). Cópialo del Integration snippet de Hi360x, en data-widget.', 'hi360x-ai-sales-agent-for-woocommerce' ),
			'error'
		);
		$widget_id = '';
	}

	if ( 'YOUR_TOKEN' === $token ) {
		add_settings_error(
			HI360X_WIDGET_OPTION,
			'hi360x_placeholder_token',
			__( 'Ese es el token de ejemplo (YOUR_TOKEN). En Hi360x crea o copia un token activo real del widget y pégalo aquí.', 'hi360x-ai-sales-agent-for-woocommerce' ),
			'error'
		);
		$token = '';
	}

	$output['widget_id'] = $widget_id;
	$output['token']     = $token;

	// Clave de la API transaccional: se conserva la existente o se genera una.
	$existing = hi360x_widget_settings();
	$api_key  = isset( $input['api_key'] ) ? sanitize_text_field( $input['api_key'] ) : '';
	if ( ! empty( $input['regenerate_api_key'] ) ) {
		$api_key = wp_generate_password( 40, false );
	} elseif ( '' === $api_key ) {
		$api_key = ! empty( $existing['api_key'] ) ? $existing['api_key'] : wp_generate_password( 40, false );
	}
	$output['api_key'] = $api_key;

	return $output;
}

function hi360x_widget_checkbox( $settings, $key, $label ) {
	?>
	<label>
		<input type="checkbox" name="<?php echo esc_attr( HI360X_WIDGET_OPTION . '[' . $key . ']' ); ?>" value="1" <?php checked( ! empty( $settings[ $key ] ) ); ?> />
		<?php echo esc_html( $label ); ?>
	</label>
	<?php
}

function hi360x_widget_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$settings = hi360x_widget_settings();
	$site_url = home_url( '/' );
	$ready    = '' !== $settings['widget_id'] && '' !== $settings['token'];
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Hi360x Agent Widget', 'hi360x-ai-sales-agent-for-woocommerce' ); ?></h1>
		<p><?php esc_html_e( 'Conecta tu agente de texto de Hi360x a este sitio de WordPress/WooCommerce en tres pasos:', 'hi360x-ai-sales-agent-for-woocommerce' ); ?></p>
		<ol>
			<li><?php esc_html_e( 'En Hi360x, abre Chat Widgets y pulsa Edit Widget en el widget de tu agente.', 'hi360x-ai-sales-agent-for-woocommerce' ); ?></li>
			<li>
				<?php
				printf(
					/* translators: %s: site URL */
					esc_html__( 'En Allowed origins agrega la URL de este sitio: %s', 'hi360x-ai-sales-agent-for-woocommerce' ),
					'<code>' . esc_html( $site_url ) . '</code>'
				);
				?>
			</li>
			<li><?php esc_html_e( 'Copia del Integration snippet el valor de data-widget (Widget ID) y tu token activo (data-token), pégalos abajo, activa el widget y guarda. También puedes pegar el snippet completo en el campo Widget ID y el plugin extrae ambos valores.', 'hi360x-ai-sales-agent-for-woocommerce' ); ?></li>
		</ol>

		<?php settings_errors( HI360X_WIDGET_OPTION ); ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'hi360x_widget_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Estado', 'hi360x-ai-sales-agent-for-woocommerce' ); ?></th>
					<td><?php hi360x_widget_checkbox( $settings, 'enabled', __( 'Activar el widget en el sitio', 'hi360x-ai-sales-agent-for-woocommerce' ) ); ?></td>
				</tr>
				<tr>
					<th scope="row">
						<label for="hi360x-widget-id"><?php esc_html_e( 'Widget ID', 'hi360x-ai-sales-agent-for-woocommerce' ); ?></label>
					</th>
					<td>
						<input type="text" id="hi360x-widget-id" name="<?php echo esc_attr( HI360X_WIDGET_OPTION . '[widget_id]' ); ?>" value="<?php echo esc_attr( $settings['widget_id'] ); ?>" class="regular-text code" placeholder="00000000-0000-0000-0000-000000000000" autocomplete="off" />
						<p class="description"><?php esc_html_e( 'Valor de data-widget en el Integration snippet de Hi360x.', 'hi360x-ai-sales-agent-for-woocommerce' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="hi360x-token"><?php esc_html_e( 'Token del widget', 'hi360x-ai-sales-agent-for-woocommerce' ); ?></label>
					</th>
					<td>
						<input type="password" id="hi360x-token" name="<?php echo esc_attr( HI360X_WIDGET_OPTION . '[token]' ); ?>" value="<?php echo esc_attr( $settings['token'] ); ?>" class="regular-text code" autocomplete="new-password" />
						<p class="description"><?php esc_html_e( 'Token activo del widget en Hi360x (data-token). No uses el texto de ejemplo YOUR_TOKEN.', 'hi360x-ai-sales-agent-for-woocommerce' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="hi360x-api-key"><?php esc_html_e( 'Clave API transaccional', 'hi360x-ai-sales-agent-for-woocommerce' ); ?></label>
					</th>
					<td>
						<input type="text" id="hi360x-api-key" name="<?php echo esc_attr( HI360X_WIDGET_OPTION . '[api_key]' ); ?>" value="<?php echo esc_attr( $settings['api_key'] ); ?>" class="regular-text code" autocomplete="off" readonly />
						<p class="description">
							<?php esc_html_e( 'Clave secreta que Hi360x usa para consultar el catálogo real y crear carritos (header X-Hi360x-Key). Se genera al guardar. No la compartas públicamente.', 'hi360x-ai-sales-agent-for-woocommerce' ); ?><br />
							<code><?php echo esc_html( rest_url( 'hi360x/v1/agent' ) ); ?></code><br />
							<code><?php echo esc_html( rest_url( 'hi360x/v1/catalog' ) ); ?></code><br />
							<code><?php echo esc_html( rest_url( 'hi360x/v1/cart-link' ) ); ?></code><br />
							<label>
								<input type="checkbox" name="<?php echo esc_attr( HI360X_WIDGET_OPTION . '[regenerate_api_key]' ); ?>" value="1" />
								<?php esc_html_e( 'Regenerar la clave al guardar (la anterior dejará de funcionar)', 'hi360x-ai-sales-agent-for-woocommerce' ); ?>
							</label>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Dónde no mostrarlo', 'hi360x-ai-sales-agent-for-woocommerce' ); ?></th>
					<td>
						<fieldset>
							<?php hi360x_widget_checkbox( $settings, 'exclude_checkout', __( 'Ocultar en el checkout de WooCommerce (recomendado)', 'hi360x-ai-sales-agent-for-woocommerce' ) ); ?><br />
							<?php hi360x_widget_checkbox( $settings, 'exclude_cart', __( 'Ocultar en el carrito', 'hi360x-ai-sales-agent-for-woocommerce' ) ); ?><br />
							<?php hi360x_widget_checkbox( $settings, 'exclude_account', __( 'Ocultar en Mi cuenta', 'hi360x-ai-sales-agent-for-woocommerce' ) ); ?><br />
							<?php hi360x_widget_checkbox( $settings, 'hide_for_admins', __( 'Ocultar para administradores conectados', 'hi360x-ai-sales-agent-for-woocommerce' ) ); ?>
						</fieldset>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<h2><?php esc_html_e( 'Comprobación rápida', 'hi360x-ai-sales-agent-for-woocommerce' ); ?></h2>
		<ul style="list-style: disc; margin-left: 20px;">
			<li>
				<?php
				echo ! empty( $settings['enabled'] )
					? esc_html__( 'Widget activado en los ajustes.', 'hi360x-ai-sales-agent-for-woocommerce' )
					: esc_html__( 'Widget desactivado: actívalo y guarda para verlo en el sitio.', 'hi360x-ai-sales-agent-for-woocommerce' );
				?>
			</li>
			<li>
				<?php
				echo $ready
					? esc_html__( 'Widget ID y token guardados.', 'hi360x-ai-sales-agent-for-woocommerce' )
					: esc_html__( 'Falta el Widget ID o el token.', 'hi360x-ai-sales-agent-for-woocommerce' );
				?>
			</li>
			<li><?php esc_html_e( 'Si el widget no aparece, revisa en Hi360x que el widget esté Activo, que el token no esté revocado y que Allowed origins contenga la URL exacta de este sitio (con https).', 'hi360x-ai-sales-agent-for-woocommerce' ); ?></li>
		</ul>
	</div>
	<?php
}

function hi360x_widget_should_load() {
	if ( is_admin() ) {
		return false;
	}

	$settings = hi360x_widget_settings();

	if ( empty( $settings['enabled'] ) || '' === $settings['widget_id'] || '' === $settings['token'] ) {
		return false;
	}

	if ( ! empty( $settings['hide_for_admins'] ) && current_user_can( 'manage_options' ) ) {
		return false;
	}

	if ( function_exists( 'is_checkout' ) && ! empty( $settings['exclude_checkout'] ) && is_checkout() && ! is_order_received_page() ) {
		return false;
	}
	if ( function_exists( 'is_cart' ) && ! empty( $settings['exclude_cart'] ) && is_cart() ) {
		return false;
	}
	if ( function_exists( 'is_account_page' ) && ! empty( $settings['exclude_account'] ) && is_account_page() ) {
		return false;
	}

	return true;
}

/**
 * Carga el script oficial de Hi360x con el Widget ID y el token guardados.
 * Formato confirmado del Integration snippet:
 * <script src="https://api.hi360x.us/javascripts/widget-embed.js"
 *   data-widget="UUID" data-token="TOKEN"></script>
 */
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! hi360x_widget_should_load() ) {
			return;
		}
		wp_enqueue_script(
			'hi360x-agent-widget',
			HI360X_WIDGET_SCRIPT_URL,
			array(),
			HI360X_WIDGET_VERSION,
			true
		);
	}
);

add_filter(
	'script_loader_tag',
	function ( $tag, $handle ) {
		if ( 'hi360x-agent-widget' !== $handle ) {
			return $tag;
		}
		$settings = hi360x_widget_settings();
		return str_replace(
			' src=',
			sprintf(
				' data-widget="%s" data-token="%s" src=',
				esc_attr( $settings['widget_id'] ),
				esc_attr( $settings['token'] )
			),
			$tag
		);
	},
	10,
	2
);

add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = hi360x_widget_settings();
		if ( ! empty( $settings['enabled'] ) && ( '' === $settings['widget_id'] || '' === $settings['token'] ) ) {
			printf(
				'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'Hi360x Agent Widget está activado pero falta el Widget ID o el token.', 'hi360x-ai-sales-agent-for-woocommerce' ),
				esc_url( admin_url( 'options-general.php?page=hi360x-ai-sales-agent-for-woocommerce' ) ),
				esc_html__( 'Completar la configuración', 'hi360x-ai-sales-agent-for-woocommerce' )
			);
		}
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		$links[] = '<a href="' . esc_url( admin_url( 'options-general.php?page=hi360x-ai-sales-agent-for-woocommerce' ) ) . '">' . esc_html__( 'Ajustes', 'hi360x-ai-sales-agent-for-woocommerce' ) . '</a>';
		return $links;
	}
);

/**
 * ------------------------------------------------------------------
 * API transaccional Hi360x (v0.3.0)
 *
 * Permite que el agente Hi360x, mediante una herramienta HTTP/API,
 * consulte el catálogo real de WooCommerce y cree un carrito listo
 * para pagar, en vez de depender de enlaces fijos en el prompt.
 *
 * Autenticación: header X-Hi360x-Key con la clave de los ajustes
 * (o Authorization: Bearer <clave>).
 *
 * Endpoints:
 *   GET  /wp-json/hi360x/v1/catalog          Catálogo publicado.
 *   GET  /wp-json/hi360x/v1/search?q=cafe    Buscar productos.
 *   POST /wp-json/hi360x/v1/cart-link        Crear enlace de carrito.
 *        Body JSON: {"items":[{"sku":"AND-CAFE-GRANO","quantity":1}]}
 *        (también acepta "id" en vez de "sku")
 *   POST /wp-json/hi360x/v1/order-status     Estado de un pedido.
 *        Body JSON: {"order_id":123,"email":"cliente@ejemplo.com"}
 *
 * El enlace de carrito lleva un token de un solo uso (30 minutos).
 * Al abrirlo, la tienda vacía el carrito, agrega los productos y
 * lleva al checkout. El pago siempre ocurre en el checkout.
 * ------------------------------------------------------------------
 */

function hi360x_api_authorized( $request ) {
	$settings = hi360x_widget_settings();
	$expected = isset( $settings['api_key'] ) ? (string) $settings['api_key'] : '';
	if ( '' === $expected ) {
		return false;
	}
	$provided = (string) $request->get_header( 'x-hi360x-key' );
	if ( '' === $provided ) {
		$auth = (string) $request->get_header( 'authorization' );
		if ( 0 === stripos( $auth, 'Bearer ' ) ) {
			$provided = trim( substr( $auth, 7 ) );
		}
	}
	return '' !== $provided && hash_equals( $expected, $provided );
}

function hi360x_api_product_data( $product ) {
	return array(
		'id'            => $product->get_id(),
		'sku'           => $product->get_sku(),
		'name'          => $product->get_name(),
		'price'         => (float) $product->get_price(),
		'regular_price' => (float) $product->get_regular_price(),
		'currency'      => get_woocommerce_currency(),
		'in_stock'      => $product->is_in_stock(),
		'stock'         => $product->get_stock_quantity(),
		'permalink'     => get_permalink( $product->get_id() ),
		'short_description' => wp_strip_all_tags( $product->get_short_description() ),
	);
}

function hi360x_api_catalog( $request ) {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return new WP_Error( 'hi360x_no_woocommerce', 'WooCommerce no está activo.', array( 'status' => 503 ) );
	}
	$search = sanitize_text_field( (string) $request->get_param( 'q' ) );
	$args   = array(
		'status' => 'publish',
		'limit'  => 100,
	);
	if ( '' !== $search ) {
		$args['s'] = $search;
	}
	$products = array();
	foreach ( wc_get_products( $args ) as $product ) {
		if ( $product->is_purchasable() ) {
			$products[] = hi360x_api_product_data( $product );
		}
	}
	return rest_ensure_response(
		array(
			'store'    => get_bloginfo( 'name' ),
			'currency' => get_woocommerce_currency(),
			'count'    => count( $products ),
			'products' => $products,
		)
	);
}

function hi360x_api_cart_link( $request ) {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return new WP_Error( 'hi360x_no_woocommerce', 'WooCommerce no está activo.', array( 'status' => 503 ) );
	}
	$items = $request->get_param( 'items' );

	// Formato plano para herramientas HTTP de clave/valor (Hi360x http_request):
	// items_text = "AND-CAFE-GRANO:1,AND-CAFE-MOLIDO:2"
	if ( ! is_array( $items ) ) {
		$items_text = (string) $request->get_param( 'items_text' );
		if ( '' === $items_text && is_string( $items ) ) {
			$items_text = $items;
		}
		$decoded = json_decode( $items_text, true );
		if ( is_array( $decoded ) ) {
			$items = $decoded;
		} elseif ( '' !== trim( $items_text ) ) {
			$items = array();
			foreach ( explode( ',', $items_text ) as $pair ) {
				$parts = array_map( 'trim', explode( ':', trim( $pair ) ) );
				if ( '' !== $parts[0] ) {
					$items[] = array(
						'sku'      => $parts[0],
						'quantity' => isset( $parts[1] ) ? (int) $parts[1] : 1,
					);
				}
			}
		}
	}

	if ( ! is_array( $items ) || empty( $items ) || count( $items ) > 20 ) {
		return new WP_Error( 'hi360x_bad_items', 'Envía items: lista de {sku o id, quantity}, o items_text "SKU:cantidad,SKU:cantidad".', array( 'status' => 400 ) );
	}

	$resolved = array();
	$subtotal = 0.0;
	foreach ( $items as $item ) {
		$quantity = isset( $item['quantity'] ) ? max( 1, min( 99, (int) $item['quantity'] ) ) : 1;
		$product  = null;
		if ( ! empty( $item['id'] ) ) {
			$product = wc_get_product( (int) $item['id'] );
		} elseif ( ! empty( $item['sku'] ) ) {
			$product_id = wc_get_product_id_by_sku( sanitize_text_field( $item['sku'] ) );
			$product    = $product_id ? wc_get_product( $product_id ) : null;
		}
		if ( ! $product || 'publish' !== $product->get_status() || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return new WP_Error(
				'hi360x_product_unavailable',
				'Producto no disponible: ' . ( isset( $item['sku'] ) ? sanitize_text_field( $item['sku'] ) : (string) ( $item['id'] ?? '' ) ),
				array( 'status' => 422 )
			);
		}
		$resolved[] = array(
			'id'       => $product->get_id(),
			'sku'      => $product->get_sku(),
			'name'     => $product->get_name(),
			'price'    => (float) $product->get_price(),
			'quantity' => $quantity,
		);
		$subtotal += (float) $product->get_price() * $quantity;
	}

	$token = bin2hex( random_bytes( 16 ) );
	set_transient( 'hi360x_cart_' . $token, $resolved, 30 * MINUTE_IN_SECONDS );

	return rest_ensure_response(
		array(
			'checkout_url' => add_query_arg( 'hi360x_cart', $token, wc_get_checkout_url() ),
			'cart_url'     => add_query_arg( 'hi360x_cart', $token, wc_get_cart_url() ),
			'items'        => $resolved,
			'subtotal'     => round( $subtotal, 2 ),
			'currency'     => get_woocommerce_currency(),
			'expires_in'   => '30 minutes, single use',
		)
	);
}

function hi360x_api_order_status( $request ) {
	if ( ! function_exists( 'wc_get_order' ) ) {
		return new WP_Error( 'hi360x_no_woocommerce', 'WooCommerce no está activo.', array( 'status' => 503 ) );
	}
	$order = wc_get_order( (int) $request->get_param( 'order_id' ) );
	$email = sanitize_email( (string) $request->get_param( 'email' ) );
	if ( ! $order || '' === $email || 0 !== strcasecmp( $order->get_billing_email(), $email ) ) {
		return new WP_Error( 'hi360x_order_not_found', 'Pedido no encontrado con esos datos.', array( 'status' => 404 ) );
	}
	$items = array();
	foreach ( $order->get_items() as $item ) {
		$items[] = array(
			'name'     => $item->get_name(),
			'quantity' => $item->get_quantity(),
		);
	}
	return rest_ensure_response(
		array(
			'order_id' => $order->get_id(),
			'status'   => $order->get_status(),
			'total'    => (float) $order->get_total(),
			'currency' => $order->get_currency(),
			'items'    => $items,
		)
	);
}

/**
 * Endpoint único para agentes con una sola herramienta HTTP:
 * POST /wp-json/hi360x/v1/agent con parámetro action:
 *   action=catalog  (opcional q=texto)        -> catálogo real
 *   action=cart     (items_text=SKU:cant,...) -> enlace de checkout
 *   action=order    (order_id + email)        -> estado del pedido
 */
function hi360x_api_agent_router( $request ) {
	$action = sanitize_key( (string) $request->get_param( 'action' ) );
	switch ( $action ) {
		case 'catalog':
		case 'search':
			return hi360x_api_catalog( $request );
		case 'cart':
		case 'cart-link':
			return hi360x_api_cart_link( $request );
		case 'order':
		case 'order-status':
			return hi360x_api_order_status( $request );
		default:
			return new WP_Error( 'hi360x_bad_action', 'action debe ser catalog, cart u order.', array( 'status' => 400 ) );
	}
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'hi360x/v1',
			'/agent',
			array(
				'methods'             => 'POST',
				'callback'            => 'hi360x_api_agent_router',
				'permission_callback' => 'hi360x_api_authorized',
			)
		);
		register_rest_route(
			'hi360x/v1',
			'/catalog',
			array(
				'methods'             => 'GET',
				'callback'            => 'hi360x_api_catalog',
				'permission_callback' => 'hi360x_api_authorized',
			)
		);
		register_rest_route(
			'hi360x/v1',
			'/search',
			array(
				'methods'             => 'GET',
				'callback'            => 'hi360x_api_catalog',
				'permission_callback' => 'hi360x_api_authorized',
			)
		);
		register_rest_route(
			'hi360x/v1',
			'/cart-link',
			array(
				'methods'             => 'POST',
				'callback'            => 'hi360x_api_cart_link',
				'permission_callback' => 'hi360x_api_authorized',
			)
		);
		register_rest_route(
			'hi360x/v1',
			'/order-status',
			array(
				'methods'             => 'POST',
				'callback'            => 'hi360x_api_order_status',
				'permission_callback' => 'hi360x_api_authorized',
			)
		);
	}
);

/**
 * Al abrir un enlace de carrito creado por el agente, carga los
 * productos en la sesión del visitante y lo lleva al checkout.
 */
add_action(
	'template_redirect',
	function () {
		if ( empty( $_GET['hi360x_cart'] ) || ! function_exists( 'WC' ) || ! WC()->cart ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		// Sin nonce de WordPress a propósito: este enlace lo abre un comprador
		// anónimo desde el chat, sin sesión. La credencial es el propio token:
		// 128 bits aleatorios, de un solo uso, guardado en un transient de
		// 30 minutos y borrado al abrirse. Solo se acepta el formato exacto
		// generado por hi360x_api_cart_link() (32 caracteres hexadecimales).
		$token = sanitize_text_field( wp_unslash( $_GET['hi360x_cart'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return;
		}
		$items = get_transient( 'hi360x_cart_' . $token );
		if ( ! is_array( $items ) || empty( $items ) ) {
			if ( function_exists( 'wc_add_notice' ) ) {
				wc_add_notice( __( 'Este enlace de carrito expiró. Pídele a nuestro asistente que lo genere de nuevo.', 'hi360x-ai-sales-agent-for-woocommerce' ), 'notice' );
			}
			wp_safe_redirect( wc_get_cart_url() );
			exit;
		}
		delete_transient( 'hi360x_cart_' . $token );
		if ( WC()->session && ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		WC()->cart->empty_cart();
		foreach ( $items as $item ) {
			WC()->cart->add_to_cart( (int) $item['id'], (int) $item['quantity'] );
		}
		// Si el envío gratis está disponible (p. ej. desde $50), preseleccionarlo
		// para que el checkout no abra con la tarifa plana marcada.
		WC()->cart->calculate_shipping();
		$chosen = array();
		foreach ( WC()->shipping()->get_packages() as $package_index => $package ) {
			if ( empty( $package['rates'] ) ) {
				continue;
			}
			foreach ( $package['rates'] as $rate_id => $rate ) {
				if ( 'free_shipping' === $rate->get_method_id() ) {
					$chosen[ $package_index ] = $rate_id;
					break;
				}
			}
		}
		if ( ! empty( $chosen ) && WC()->session ) {
			WC()->session->set( 'chosen_shipping_methods', $chosen );
		}
		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}
);
