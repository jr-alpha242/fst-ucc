<?php

require dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Core\ExceptionHandler;

$mode = $argv[1] ?? 'production';

$_ENV['APP_DEBUG'] = $mode === 'development' ? 'true' : 'false';

$exception = new RuntimeException(
    'Erreur de test du gestionnaire.'
);

ExceptionHandler::handle($exception);
