<?php
/**
 * Página do plugin no admin (WooCommerce > Avise-me): conectar à Demairan, abrir o painel e desconectar.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'woocommerce', 'Avise-me', 'Avise-me', 'manage_woocommerce', 'demairan-avise-me', 'demairan_avise_me_pagina' );
	},
	60
);

// Link "Configurações" na lista de plugins.
add_filter(
	'plugin_action_links_' . plugin_basename( DEMAIRAN_AVISE_ME_ARQUIVO ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=demairan-avise-me' ) ) . '">Configurações</a>' );
		return $links;
	}
);

function demairan_avise_me_pagina() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$site   = demairan_avise_me_site();
	$status = $site && demairan_avise_me_consentiu() ? demairan_avise_me_status( true ) : array( 'conectada' => false );
	?>
	<div class="wrap">
		<h1>Avise-me</h1>
		<p>O botão “Avise-me quando voltar” aparece nos produtos e variações esgotados. Quando o estoque volta, o cliente recebe o aviso por e-mail.</p>
		<?php if ( isset( $_GET['desconectado'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success"><p>A loja foi desconectada da Demairan.</p></div>
		<?php endif; ?>

		<?php if ( ! $site ) : ?>
			<div class="notice notice-error inline">
				<p><strong>A loja precisa de HTTPS.</strong> A Demairan só conecta lojas com endereço em https://. Ative o certificado SSL na hospedagem e confira o endereço em Configurações &gt; Geral.</p>
			</div>
		<?php elseif ( ! class_exists( 'WooCommerce' ) ) : ?>
			<div class="notice notice-error inline"><p>Ative o WooCommerce para usar o Avise-me.</p></div>
		<?php elseif ( $status['conectada'] ) : ?>
			<p><span class="dashicons dashicons-yes-alt" style="color:#008a20"></span> <strong>Conectado à Demairan.</strong> O botão já aparece nos produtos esgotados.</p>
			<p>
				<a class="button button-primary" target="_blank" rel="noopener" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=demairan_avise_me_painel' ), 'demairan_avise_me_painel' ) ); ?>">Abrir o painel da Demairan</a>
			</p>
			<p>No painel você acompanha quem está esperando cada produto, personaliza o botão e a mensagem e vê as vendas recuperadas.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Desconectar a loja da Demairan? O botão sai da vitrine e o app é cancelado.');">
				<input type="hidden" name="action" value="demairan_avise_me_desconectar" />
				<?php wp_nonce_field( 'demairan_avise_me_desconectar' ); ?>
				<button type="submit" class="button-link button-link-delete">Desconectar da Demairan</button>
			</form>
		<?php else : ?>
			<p>Conecte a loja para começar. O WooCommerce vai pedir sua autorização para a Demairan ler os produtos e pedidos e cadastrar os avisos de mudança de estoque. São 14 dias grátis; depois, R$ 49,90 por mês, por Pix, boleto ou cartão.</p>
			<p>Ao conectar, o endereço e o nome da loja vão para a Demairan (api.demairan.com.br). Antes disso, o plugin não envia nada. Veja os <a href="https://demairan.com.br/termos/" target="_blank" rel="noopener">Termos de Uso</a> e a <a href="https://demairan.com.br/privacidade/" target="_blank" rel="noopener">Política de Privacidade</a>.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="demairan_avise_me_conectar" />
				<?php wp_nonce_field( 'demairan_avise_me_conectar' ); ?>
				<button type="submit" class="button button-primary button-hero">Conectar à Demairan</button>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

// "Conectar à Demairan": registra o consentimento e leva o administrador à Demairan por POST, no navegador (a chave do
// plugin vai no corpo, não no endereço).
add_action(
	'admin_post_demairan_avise_me_conectar',
	function () {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'demairan_avise_me_conectar' ) ) {
			wp_die( 'Sem permissão.' );
		}
		$site = demairan_avise_me_site();
		if ( ! $site ) {
			wp_die( 'A loja precisa de HTTPS para usar a Demairan.' );
		}
		update_option( DEMAIRAN_AVISE_ME_OPCAO_CONSENTIU, time(), false );
		delete_transient( 'demairan_avise_me_status' );
		?>
		<!DOCTYPE html>
		<html lang="pt-BR"><head><meta charset="utf-8"><title>Conectando à Demairan…</title></head>
		<body>
			<form id="demairan-conectar" method="post" action="<?php echo esc_url( DEMAIRAN_AVISE_ME_API . '/woocommerce/conectar' ); ?>">
				<input type="hidden" name="site" value="<?php echo esc_attr( $site ); ?>" />
				<input type="hidden" name="nome" value="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" />
				<input type="hidden" name="segredo" value="<?php echo esc_attr( demairan_avise_me_segredo() ); ?>" />
				<input type="hidden" name="origem" value="woocommerce-plugin" />
				<p>Conectando à Demairan…</p>
				<noscript><button type="submit">Continuar</button></noscript>
			</form>
			<script>document.getElementById('demairan-conectar').submit();</script>
		</body></html>
		<?php
		exit;
	}
);

// "Abrir o painel": assina na hora do clique (a assinatura vale 5 minutos) e leva ao login da Demairan.
add_action(
	'admin_post_demairan_avise_me_painel',
	function () {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'demairan_avise_me_painel' ) ) {
			wp_die( 'Sem permissão.' );
		}
		$assinatura = demairan_avise_me_assinatura();
		if ( ! $assinatura ) {
			wp_die( 'A loja precisa de HTTPS para usar a Demairan.' );
		}
		wp_redirect( add_query_arg( $assinatura, DEMAIRAN_AVISE_ME_API . '/woocommerce/entrar' ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}
);

add_action(
	'admin_post_demairan_avise_me_desconectar',
	function () {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'demairan_avise_me_desconectar' ) ) {
			wp_die( 'Sem permissão.' );
		}
		demairan_avise_me_desconectar();
		wp_safe_redirect( admin_url( 'admin.php?page=demairan-avise-me&desconectado=1' ) );
		exit;
	}
);

/** Avisa a Demairan (cancela o app e esquece as chaves) e apaga as chaves da REST API que a conexão criou. */
function demairan_avise_me_desconectar() {
	$assinatura = demairan_avise_me_consentiu() ? demairan_avise_me_assinatura() : null;
	if ( $assinatura ) {
		wp_remote_post( add_query_arg( $assinatura, DEMAIRAN_AVISE_ME_API . '/woocommerce/desconectar' ), array( 'timeout' => 10 ) );
	}
	global $wpdb;
	// A autorização do WooCommerce dá às chaves a descrição "Demairan Avise-me - API (data)".
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}woocommerce_api_keys WHERE description LIKE %s", $wpdb->esc_like( 'Demairan Avise-me' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	delete_option( DEMAIRAN_AVISE_ME_OPCAO_LOJA );
	delete_option( DEMAIRAN_AVISE_ME_OPCAO_CONSENTIU );
	delete_transient( 'demairan_avise_me_status' );
}
