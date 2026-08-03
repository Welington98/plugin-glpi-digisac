<?php

/**
 * Digisac plugin - messages activity list.
 */

use GlpiPlugin\Digisac\Message;

include('../../../inc/includes.php');

Session::checkRight('plugin_digisac_config', READ);

Html::header(
    Message::getTypeName(Session::getPluralNumber()),
    $_SERVER['PHP_SELF'],
    'tools',
    'message'
);

Search::show(Message::class);

Html::footer();
