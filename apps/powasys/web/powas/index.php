<?php

require_once('../api_auth.php');
powasys_require_api_token();

echo json_encode($powas);
