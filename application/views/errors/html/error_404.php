<?php
defined('BASEPATH') OR exit('No direct script access allowed');
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>404 Page Not Found</title>
<style type="text/css">
*, *::before, *::after { box-sizing: border-box; }
body {
	margin: 0;
	min-height: 100vh;
	background: #f3f5fb;
	color: #1b2440;
	font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
	-webkit-font-smoothing: antialiased;
	display: flex;
	align-items: center;
	justify-content: center;
	padding: 32px 16px;
}
.error-card {
	width: 100%;
	max-width: 460px;
	background: #fff;
	border: 1px solid #e0e4ec;
	border-radius: 10px;
	box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
	padding: 32px 28px;
	text-align: center;
}
.error-code {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	padding: 4px 10px;
	margin-bottom: 14px;
	border-radius: 999px;
	background: #eff4ff;
	color: #526bc7;
	font-size: 12px;
	font-weight: 600;
	letter-spacing: 0.04em;
}
h1 {
	margin: 0 0 8px;
	font-size: 20px;
	font-weight: 600;
	line-height: 1.3;
	color: #1b2440;
}
.error-message {
	font-size: 13.5px;
	line-height: 1.55;
	color: #5c6378;
}
.error-message p {
	margin: 0 0 8px;
}
.error-message p:last-child {
	margin-bottom: 0;
}
.error-actions {
	margin-top: 20px;
	display: flex;
	justify-content: center;
	gap: 8px;
}
.error-btn {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	height: 36px;
	padding: 0 16px;
	border-radius: 6px;
	border: 1px solid #526bc7;
	background: #526bc7;
	color: #fff;
	font-size: 13.5px;
	font-weight: 500;
	text-decoration: none;
	cursor: pointer;
}
.error-btn:hover {
	border-color: #4259ad;
	background: #4259ad;
}
</style>
</head>
<body>
	<div class="error-card">
		<div class="error-code">404</div>
		<h1><?php echo $heading; ?></h1>
		<div class="error-message"><?php echo $message; ?></div>
		<div class="error-actions">
			<button type="button" class="error-btn" onclick="history.back()">Go back</button>
		</div>
	</div>
</body>
</html>
