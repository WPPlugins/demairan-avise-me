<?php
/**
 * O botão na página do produto. O PHP só marca o lugar (depois do botão de comprar) com a loja e o produto; o
 * JavaScript pede a configuração à Demairan (texto e cor do painel), mostra o formulário quando o produto ou a variação
 * escolhida está esgotada e manda o pedido de aviso para a API (as mesmas rotas /vitrine do botão da Nuvemshop).
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'woocommerce_single_product_summary',
	function () {
		global $product;
		if ( ! $product instanceof WC_Product || ! in_array( $product->get_type(), array( 'simple', 'variable' ), true ) ) {
			return;
		}
		// A Demairan devolve o id também da loja desconectada: sem conexão, nada vai para a página.
		$status = get_option( DEMAIRAN_AVISE_ME_OPCAO_LOJA ) ? null : demairan_avise_me_status();
		$loja   = $status ? ( $status['conectada'] ? $status['lojaId'] : null ) : get_option( DEMAIRAN_AVISE_ME_OPCAO_LOJA );
		if ( ! $loja ) {
			return;
		}
		wp_enqueue_style( 'demairan-avise-me', plugins_url( 'assets/avise-me.css', DEMAIRAN_AVISE_ME_ARQUIVO ), array(), DEMAIRAN_AVISE_ME_VERSAO );
		wp_enqueue_script( 'demairan-avise-me', plugins_url( 'assets/avise-me.js', DEMAIRAN_AVISE_ME_ARQUIVO ), array( 'jquery' ), DEMAIRAN_AVISE_ME_VERSAO, true );
		// Produto simples: esgotado já na carga da página. Variável: depende da variação escolhida (evento found_variation).
		printf(
			'<div class="demairan-avise-me" hidden data-api="%s" data-loja="%s" data-produto="%d" data-tipo="%s" data-esgotado="%s"></div>',
			esc_attr( DEMAIRAN_AVISE_ME_API ),
			esc_attr( $loja ),
			(int) $product->get_id(),
			esc_attr( $product->get_type() ),
			$product->is_type( 'simple' ) && ! $product->is_in_stock() ? '1' : '0'
		);
	},
	35
);
