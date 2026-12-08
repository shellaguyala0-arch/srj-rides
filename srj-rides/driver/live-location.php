<?php

require_once __DIR__ . '/../includes/auth.php';

auth_require_role(['DRIVER']);

require_once __DIR__ . '/../includes/live-location-page.php';
