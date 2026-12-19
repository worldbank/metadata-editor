<?php
  $user_info = build_editor_user_info(null, true);
  $page_title = function_exists('t') ? t('editor_access_required_title') : 'Editor access required';
?>
<!DOCTYPE html>
<html>

<head>
  <meta charset="utf-8">
  <title><?php echo html_escape($page_title); ?></title>
  <link rel="icon" href="<?php echo base_url();?>favicon.ico">
  <link href="https://fonts.googleapis.com/css?family=Roboto:300,400,500,600,700" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/mdi.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/vuetify.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/styles.css?v=<?php echo @filemtime(FCPATH.'vue-app/assets/styles.css');?>" rel="stylesheet">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, minimal-ui">
</head>

<body class="layout-top-nav">
  <script>
    var CI = {
      'site_url': '<?php echo site_url(); ?>',
      'base_url': '<?php echo base_url(); ?>',
      'user_info': <?php echo json_encode($user_info); ?>
    };
  </script>

  <div id="app" data-app>
    <v-app>
      <div class="wrapper">
        <vue-global-site-header></vue-global-site-header>
        <div class="auth-shell auth-shell-in-app" v-cloak>
          <v-card class="page-card auth-card is-wide is-centered">
            <div class="auth-status-icon is-info" aria-hidden="true">
              <span class="mdi mdi-shield-lock-outline"></span>
            </div>
            <h1 class="auth-title">{{ $t('editor_access_required_title') }}</h1>
            <p class="auth-sub">{{ $t('editor_access_required_message') }}</p>

            <div v-if="canAccessSiteAdmin" class="auth-links is-stacked">
              <p class="auth-sub is-tight">{{ $t('editor_access_required_admin_hint') }}</p>
              <v-btn class="page-btn page-btn-primary" color="primary" depressed small @click="goToUsers">
                {{ $t('title_user_management') }}
              </v-btn>
            </div>
          </v-card>
        </div>
      </div>
    </v-app>
  </div>

  <script src="<?php echo base_url();?>vue-app/assets/vue.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vuetify.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/axios.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vue-i18n.min.js"></script>
  <script>
    <?php echo $this->load->view('editor_common/global-site-header-component.js', null, true); ?>

    const translation_messages = {
      default: <?php echo json_encode($translations, JSON_HEX_APOS); ?>
    };

    const i18n = new VueI18n({
      locale: 'default',
      messages: translation_messages,
    });

    const vuetify = new Vuetify({
      theme: {
        themes: {
          light: {
            primary: '#526bc7',
            'primary-dark': '#0c1a4d',
          },
        },
      },
    });

    new Vue({
      el: '#app',
      vuetify,
      i18n,
      data: {
        canAccessSiteAdmin: !!(CI.user_info && CI.user_info.can_access_site_admin)
      },
      methods: {
        goToUsers() {
          window.location.href = CI.site_url + '/admin/users';
        }
      }
    });
  </script>
</body>
</html>
