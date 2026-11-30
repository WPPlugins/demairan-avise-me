<?php
/**
 * Plugin Name:       Demairan Avise-me
 * Plugin URI:        https://demairan.com.br/avise-me
 * Description:       Botão "Avise-me quando voltar" nos produtos e variações esgotados. Quando o estoque volta, o cliente recebe o aviso por e-mail, com link direto para comprar.
 * Version:           0.3.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Demairan
 * Author URI:        https://demairan.com.br
 * License:           GPL-2.0-or-later
 * Text Domain:       demairan-avise-me
 * WC requires at least: 8.0
 *
 * A conexão usa a autorização do próprio WooCommerce (/wc-auth/v1/authorize): o administrador libera as chaves da
 * REST API para a Demairan, que cadastra os webhooks de produto e pedido. Este plugin guarda uma chave própria
 * (gerada na ativação) com que assina os pedidos à API da Demairan: status, "Abrir painel" e desconectar.
 */

defined( 'ABSPATH' ) || exit;

define( 'DEMAIRAN_AVISE_ME_VERSAO', '0.3.1' );
define( 'DEMAIRAN_AVISE_ME_ARQUIVO', __FILE__ );

// Endereço da API da Demairan. Para testes, defina DEMAIRAN_AVISE_ME_API no wp-config.php.
if ( ! defined( 'DEMAIRAN_AVISE_ME_API' ) ) {
	define( 'DEMAIRAN_AVISE_ME_API', 'https://api.demairan.com.br' );
}

const DEMAIRAN_AVISE_ME_OPCAO_SEGREDO = 'demairan_avise_me_segredo';
const DEMAIRAN_AVISE_ME_OPCAO_LOJA    = 'demairan_avise_me_loja';
const DEMAIRAN_AVISE_ME_OPCAO_CONSENTIU = 'demairan_avise_me_consentiu';

/**
 * O administrador clicou em "Conectar à Demairan". Só depois disso o plugin fala com a API da Demairan (diretriz 7 do
 * WordPress.org: nada de contato com servidor externo sem consentimento). Loja conectada numa versão anterior conta como
 * consentida.
 */
function demairan_avise_me_consentiu() {
	return (bool) get_option( DEMAIRAN_AVISE_ME_OPCAO_CONSENTIU ) || (bool) get_option( DEMAIRAN_AVISE_ME_OPCAO_LOJA );
}

/**
 * O endereço da loja como a API da Demairan espera: https, host em minúsculas e sem barra no fim. Null se a loja não
 * usa HTTPS (a Demairan só conecta lojas com HTTPS).
 */
function demairan_avise_me_site() {
	$partes = wp_parse_url( home_url() );
	if ( empty( $partes['host'] ) || ( $partes['scheme'] ?? '' ) !== 'https' || ! empty( $partes['port'] ) ) {
		return null;
	}
	return 'https://' . strtolower( $partes['host'] ) . rtrim( $partes['path'] ?? '', '/' );
}

/** A chave do plugin, gerada uma vez. Vai para a Demairan na conexão. */
function demairan_avise_me_segredo() {
	$segredo = get_option( DEMAIRAN_AVISE_ME_OPCAO_SEGREDO );
	if ( ! $segredo ) {
		$segredo = wp_generate_password( 48, false, false );
		update_option( DEMAIRAN_AVISE_ME_OPCAO_SEGREDO, $segredo, false );
	}
	return $segredo;
}

/** Os parâmetros assinados de um pedido do plugin: site, ts e sig = HMAC-SHA256 de "{site}\n{ts}" com a chave do plugin. */
function demairan_avise_me_assinatura() {
	$site = demairan_avise_me_site();
	if ( ! $site ) {
		return null;
	}
	$ts = time();
	return array(
		'site' => $site,
		'ts'   => $ts,
		'sig'  => hash_hmac( 'sha256', $site . "\n" . $ts, demairan_avise_me_segredo() ),
	);
}

/**
 * Consulta na Demairan se a loja está conectada e guarda o id dela (o botão da vitrine usa). Guarda a resposta por
 * 12 horas para não perguntar a cada página.
 */
function demairan_avise_me_status( $forcar = false ) {
	$cache = get_transient( 'demairan_avise_me_status' );
	if ( ! $forcar && is_array( $cache ) ) {
		return $cache;
	}
	$status = array( 'conectada' => false, 'lojaId' => null );
	// Antes de o administrador conectar, não pergunta nada à Demairan.
	if ( ! demairan_avise_me_consentiu() ) {
		return $status;
	}
	$assinatura = demairan_avise_me_assinatura();
	if ( $assinatura ) {
		$resposta = wp_remote_get( add_query_arg( $assinatura, DEMAIRAN_AVISE_ME_API . '/woocommerce/status' ), array( 'timeout' => 10 ) );
		if ( ! is_wp_error( $resposta ) && 200 === wp_remote_retrieve_response_code( $resposta ) ) {
			$corpo  = json_decode( wp_remote_retrieve_body( $resposta ), true );
			$status = array(
				'conectada' => ! empty( $corpo['conectada'] ),
				'lojaId'    => isset( $corpo['lojaId'] ) ? sanitize_text_field( $corpo['lojaId'] ) : null,
			);
		} elseif ( is_wp_error( $resposta ) ) {
			// Sem resposta da Demairan: mantém o que já sabia, por pouco tempo.
			$status = array(
				'conectada' => (bool) get_option( DEMAIRAN_AVISE_ME_OPCAO_LOJA ),
				'lojaId'    => get_option( DEMAIRAN_AVISE_ME_OPCAO_LOJA ) ?: null,
			);
			set_transient( 'demairan_avise_me_status', $status, 10 * MINUTE_IN_SECONDS );
			return $status;
		}
	}
	if ( $status['conectada'] && $status['lojaId'] ) {
		update_option( DEMAIRAN_AVISE_ME_OPCAO_LOJA, $status['lojaId'], false );
		set_transient( 'demairan_avise_me_status', $status, 12 * HOUR_IN_SECONDS );
	} else {
		// "Não conectada" vale só 1 minuto: a conexão termina no painel da Demairan, sem voltar ao WordPress, e o botão
		// tem de aparecer logo depois dela, não 12 horas depois (#187).
		delete_option( DEMAIRAN_AVISE_ME_OPCAO_LOJA );
		set_transient( 'demairan_avise_me_status', $status, MINUTE_IN_SECONDS );
	}
	return $status;
}

register_activation_hook( __FILE__, 'demairan_avise_me_segredo' );

require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/vitrine.php';

// A Demairan confere se o plugin está ativo na loja (diagnóstico do painel).
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'demairan-avise-me/v1',
			'/status',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => function () {
					return array( 'versao' => DEMAIRAN_AVISE_ME_VERSAO );
				},
			)
		);
	}
);

// Compatível com o armazenamento de pedidos em tabelas próprias do WooCommerce (HPOS): o plugin não lê pedidos.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', DEMAIRAN_AVISE_ME_ARQUIVO, true );
		}
	}
);
