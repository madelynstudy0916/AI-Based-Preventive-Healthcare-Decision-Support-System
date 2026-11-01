<?php

require_once dirname(__DIR__).'/vendor/autoload.php';

// Opt in before Tests\TestCase creates Laravel. No Dotenv or application DB bootstrap here.
define('CAREPULSE_PROCESS_ONLY_TESTS', true);
