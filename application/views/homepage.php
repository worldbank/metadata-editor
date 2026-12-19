<!DOCTYPE html>
<html>
<head>
  <title><?php echo html_escape($this->lang->line('about') ?: 'Metadata Editor'); ?></title>
  <link rel="icon" href="<?php echo base_url();?>favicon.ico">
  <link href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/mdi.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/vuetify.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/styles.css?v=<?php echo @filemtime(FCPATH.'vue-app/assets/styles.css');?>" rel="stylesheet">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, minimal-ui">
  <?php
    $user_info = build_editor_user_info(null, true);
  ?>
  <style>
    .about-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
      gap: 16px;
    }
    .about-tile {
      display: flex;
      flex-direction: column;
      padding: 20px;
      border: 1px solid #e3e6ef;
      border-radius: 10px;
      background: #fff;
      transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .about-tile:hover {
      border-color: #c5cde3;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
    }
    .about-tile-icon {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 40px;
      height: 40px;
      border-radius: 8px;
      background: #eef2ff;
      color: #526bc7;
      font-size: 22px;
      margin-bottom: 12px;
    }
    .about-tile-title {
      font-size: 15px;
      font-weight: 600;
      color: #1b2440;
      text-decoration: none;
      margin-bottom: 4px;
    }
    .about-tile-title:hover {
      color: #526bc7;
      text-decoration: underline;
    }
    .about-tile-desc {
      font-size: 13.5px;
      line-height: 1.45;
      color: #5c6680;
    }
    .about-tile-desc a {
      color: #526bc7;
      text-decoration: none;
    }
    .about-tile-desc a:hover {
      text-decoration: underline;
    }
  </style>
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
    <div class="wrapper">
      <v-app>
        <vue-global-site-header></vue-global-site-header>
        <global-sidebar></global-sidebar>

        <div class="container-fluid projects-page" v-cloak>
          <div class="page-card">
            <div class="page-card-head">
              <div class="d-flex align-center flex-wrap" style="gap: 10px;">
                <h1 class="page-card-title mb-0">Metadata Editor</h1>
                <span class="templates-badge">v<?php echo html_escape(APP_VERSION); ?></span>
              </div>
            </div>
            <div class="pa-5">
              <div class="about-grid">
                <div class="about-tile">
                  <span class="about-tile-icon"><span class="mdi mdi-book-open-page-variant-outline" aria-hidden="true"></span></span>
                  <a class="about-tile-title" href="https://worldbank.github.io/metadata-editor-docs/" target="_blank" rel="noopener">Documentation</a>
                  <div class="about-tile-desc">Learn about the Metadata Editor features.</div>
                </div>

                <div class="about-tile">
                  <span class="about-tile-icon"><span class="mdi mdi-file-tree-outline" aria-hidden="true"></span></span>
                  <a class="about-tile-title" href="https://worldbank.github.io/schema-guide/" target="_blank" rel="noopener">Schema Guide</a>
                  <div class="about-tile-desc">Field level documentation for all data types.</div>
                </div>

                <div class="about-tile">
                  <span class="about-tile-icon"><span class="mdi mdi-forum-outline" aria-hidden="true"></span></span>
                  <a class="about-tile-title" href="https://github.com/worldbank/metadata-editor/discussions" target="_blank" rel="noopener">Community</a>
                  <div class="about-tile-desc">
                    <a href="https://github.com/worldbank/metadata-editor/discussions" target="_blank" rel="noopener">Online community for Q&amp;A</a>
                    and
                    <a href="https://github.com/worldbank/metadata-editor/issues" target="_blank" rel="noopener">issue reporting</a>.
                  </div>
                </div>

                <div class="about-tile">
                  <span class="about-tile-icon"><span class="mdi mdi-code-tags" aria-hidden="true"></span></span>
                  <a class="about-tile-title" href="<?php echo html_escape(base_url('api-documentation/editor/index.html')); ?>" target="_blank" rel="noopener">API Documentation</a>
                  <div class="about-tile-desc">Editor OpenAPI specification.</div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </v-app>
    </div>
  </div>

  <script src="<?php echo base_url();?>vue-app/assets/vue-i18n.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vue.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vuetify.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/axios.min.js"></script>

  <script>
    <?php
      echo $this->load->view("vue/vue-global-eventbus.js", null, true);
      echo $this->load->view("editor_common/global-site-header-component.js", null, true);
      echo $this->load->view("editor_common/global-sidebar-component.js", null, true);
    ?>
  </script>

  <script>
    (function () {
      var translations = <?php echo json_encode(isset($translations) ? $translations : array(), JSON_UNESCAPED_UNICODE); ?>;
      var i18n = new VueI18n({ locale: 'default', messages: { default: translations } });
      var vuetify = new Vuetify({
        theme: {
          themes: {
            light: {
              primary: '#526bc7',
              'primary-dark': '#0c1a4d',
              secondary: '#b0bec5',
              accent: '#8c9eff',
              error: '#b71c1c'
            }
          }
        }
      });

      new Vue({
        el: '#app',
        i18n: i18n,
        vuetify: vuetify
      });
    })();
  </script>
</body>
</html>
