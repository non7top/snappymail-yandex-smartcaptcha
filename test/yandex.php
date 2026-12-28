<?php

header('Content-Type: application/json');
if ('server-down' === ($_POST['token'] ?? '')) {
	http_response_code(500);
}
$ok = 'POST' === $_SERVER['REQUEST_METHOD']
	&& 'test-server-key' === ($_POST['secret'] ?? '')
	&& in_array($_POST['token'] ?? '', array('good', 'server-down'), true)
	&& !empty($_POST['ip']);
echo json_encode(array('status' => $ok ? 'ok' : 'failed'));
