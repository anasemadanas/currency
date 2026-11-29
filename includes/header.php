<?php
require_once __DIR__ . "/i18n.php";
$locale = app_locale();
$user = current_user();
$page = basename($_SERVER["SCRIPT_NAME"]);
if ($user) {
    header("Cache-Control: private, no-store, max-age=0");
}
?>
<!DOCTYPE html>
<html lang="<?= htmlentities($locale, ENT_QUOTES, "UTF-8") ?>" dir="<?= $locale === "ar" ? "rtl" : "ltr" ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlentities($page_title) ?> - Smart Currency Converter</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>

<header class="navbar">
    <div class="brand">
        <span class="brand-name">Smart Currency Converter</span>
    </div>

    <?php if ($user): ?>
        <nav class="navigation" aria-label="<?= htmlentities(app_text("nav_aria"), ENT_QUOTES, "UTF-8") ?>">
            <a href="index.php" class="nav-link<?= $page === "index.php" ? " active" : "" ?>"><?= htmlentities(app_text("nav_converter"), ENT_QUOTES, "UTF-8") ?></a>
            <a href="gold.php" class="nav-link<?= $page === "gold.php" ? " active" : "" ?>"><?= htmlentities(app_text("nav_gold"), ENT_QUOTES, "UTF-8") ?></a>
            <a href="crypto.php" class="nav-link<?= $page === "crypto.php" ? " active" : "" ?>"><?= htmlentities(app_text("nav_crypto"), ENT_QUOTES, "UTF-8") ?></a>
            <a href="dashboard.php" class="nav-link<?= $page === "dashboard.php" ? " active" : "" ?>">
                <span class="nav-icon">▦</span> <?= htmlentities(app_text("nav_dashboard"), ENT_QUOTES, "UTF-8") ?>
            </a>
            <a href="profile.php" class="nav-link<?= $page === "profile.php" ? " active" : "" ?>">
                <span class="nav-icon">👤</span> <?= htmlentities(app_text("nav_profile"), ENT_QUOTES, "UTF-8") ?>
            </a>
            <a href="plans.php" class="nav-link<?= $page === "plans.php" ? " active" : "" ?>"><?= htmlentities(app_text("nav_plans"), ENT_QUOTES, "UTF-8") ?></a>
            <?php if ($user["role"] === "admin"): ?>
                <a href="admin.php" class="nav-link<?= $page === "admin.php" ? " active" : "" ?>">
                    <span class="nav-icon">⚙</span> <?= htmlentities(app_text("nav_admin"), ENT_QUOTES, "UTF-8") ?>
                </a>
            <?php endif; ?>
            <span class="nav-divider"></span>
            <span class="user-menu">
                <span class="user-icon">👤</span> <?= htmlentities($user["username"]) ?>
            </span>
            <form method="post" action="logout.php">
                <?= csrf_field() ?>
                <button type="submit" class="nav-link"><?= htmlentities(app_text("nav_logout"), ENT_QUOTES, "UTF-8") ?></button>
            </form>
        </nav>
    <?php else: ?>
        <nav class="navigation guest-navigation" aria-label="<?= htmlentities(app_text("nav_aria"), ENT_QUOTES, "UTF-8") ?>">
            <a href="index.php" class="nav-link<?= $page === "index.php" ? " active" : "" ?>"><?= htmlentities(app_text("nav_converter"), ENT_QUOTES, "UTF-8") ?></a>
            <a href="gold.php" class="nav-link<?= $page === "gold.php" ? " active" : "" ?>"><?= htmlentities(app_text("nav_gold"), ENT_QUOTES, "UTF-8") ?></a>
            <a href="crypto.php" class="nav-link<?= $page === "crypto.php" ? " active" : "" ?>"><?= htmlentities(app_text("nav_crypto"), ENT_QUOTES, "UTF-8") ?></a>
            <a href="plans.php" class="nav-link<?= $page === "plans.php" ? " active" : "" ?>"><?= htmlentities(app_text("nav_plans"), ENT_QUOTES, "UTF-8") ?></a>
            <a href="login.php" class="nav-link<?= $page === "login.php" ? " active" : "" ?>"><?= htmlentities(app_text("nav_login"), ENT_QUOTES, "UTF-8") ?></a>
            <a href="register.php" class="nav-link<?= $page === "register.php" ? " active" : "" ?>"><?= htmlentities(app_text("nav_register"), ENT_QUOTES, "UTF-8") ?></a>
        </nav>
    <?php endif; ?>
    <div class="language-switch" aria-label="<?= htmlentities(app_text("language"), ENT_QUOTES, "UTF-8") ?>">
        <a href="?lang=en" lang="en"<?= $locale === "en" ? ' aria-current="true"' : "" ?>><?= htmlentities(app_text("english"), ENT_QUOTES, "UTF-8") ?></a>
        <a href="?lang=ar" lang="ar"<?= $locale === "ar" ? ' aria-current="true"' : "" ?>><?= htmlentities(app_text("arabic"), ENT_QUOTES, "UTF-8") ?></a>
    </div>
</header>

<main class="main-content">
