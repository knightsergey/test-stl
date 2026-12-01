<?php
require __DIR__ . '/../lib/bootstrap.php';

http_response_code(410);
header('Content-Type: text/plain; charset=utf-8');
echo billing_weight_run_blocked_message();
