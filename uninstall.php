<?php
/**
 * Desinstalação: desconecta a loja da Demairan (cancela o app) e apaga o que o plugin guardou. Desativar sem desinstalar
 * só tira o botão da vitrine; a loja continua conectada até ser desinstalada ou desconectada.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/demairan-avise-me.php';

demairan_avise_me_desconectar();
delete_option( DEMAIRAN_AVISE_ME_OPCAO_SEGREDO );
