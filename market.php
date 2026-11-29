<?php
require_once "includes/auth.php";
require_once "includes/i18n.php";
app_locale();

header("Location: gold.php", true, 302);
exit;
