<?php

/**
 * Digisac plugin - matched contacts list (entity/category overrides).
 */

use GlpiPlugin\Digisac\Contact;

include('../../../inc/includes.php');

Session::checkRight('plugin_digisac_config', READ);

Html::header(
    Contact::getTypeName(Session::getPluralNumber()),
    $_SERVER['PHP_SELF'],
    'tools',
    'contact'
);

Search::show(Contact::class);

Html::footer();
