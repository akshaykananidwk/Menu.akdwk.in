<?php
/** Rider sign-in lives in the Staff App (role: Delivery). */
require_once dirname(__DIR__) . '/config/config.php';
redirect(BASE_URL . '/app/?role=rider');
