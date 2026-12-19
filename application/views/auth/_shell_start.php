<?php
$ci = get_instance();
$page_title = isset($page_title) && $page_title !== '' ? $page_title : t('login');
$website_title = trim((string) $ci->config->item('website_title'));
if ($website_title === '') {
    $website_title = 'Metadata Editor';
}
$asset_base = rtrim(preg_replace('#/index\.php/?$#', '', base_url()), '/');
$is_popup = !empty($popup_mode);
$card_class = 'auth-card';
if (!empty($wide)) {
    $card_class .= ' is-wide';
}
if (!empty($centered)) {
    $card_class .= ' is-centered';
}
$shell_class = 'auth-shell' . ($is_popup ? ' is-popup' : '');
$show_brand = !isset($show_brand) || $show_brand;
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title><?php echo html_escape($page_title); ?> — <?php echo html_escape($website_title); ?></title>
  <link rel="icon" href="<?php echo html_escape($asset_base); ?>/favicon.ico">
  <link href="https://fonts.googleapis.com/css?family=Roboto:300,400,500,600,700" rel="stylesheet">
  <link href="<?php echo html_escape($asset_base); ?>/vue-app/assets/mdi.min.css" rel="stylesheet">
  <link href="<?php echo html_escape($asset_base); ?>/vue-app/assets/styles.css?v=<?php echo @filemtime(FCPATH . 'vue-app/assets/styles.css'); ?>" rel="stylesheet">
  <?php if (!empty($include_jquery)): ?>
  <script src="<?php echo html_escape($asset_base); ?>/vue-app/assets/jquery.min.js"></script>
  <?php endif; ?>
  <?php if (!empty($frame_bust)): ?>
  <script type="text/javascript">
    if (top.frames.length !== 0) {
      top.location = self.document.location;
    }
  </script>
  <?php endif; ?>
  <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body class="auth-body">
  <div class="<?php echo $shell_class; ?>">
    <?php if ($show_brand): ?>
    <a class="auth-brand" href="<?php echo html_escape(site_url()); ?>">
      <span class="auth-brand-mark">
        <img src="<?php echo html_escape($asset_base); ?>/vue-app/assets/images/logo-white.svg" alt="">
      </span>
      <span class="auth-brand-name"><?php echo html_escape($website_title); ?></span>
    </a>
    <?php endif; ?>
    <div class="<?php echo $card_class; ?>">
