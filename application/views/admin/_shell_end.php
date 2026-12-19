        </div>
      </v-app>
    </div>
  </div>

  <script src="<?php echo base_url('vue-app/assets/vue.min.js'); ?>"></script>
  <script src="<?php echo base_url('vue-app/assets/vuetify.min.js'); ?>"></script>
  <script src="<?php echo base_url('vue-app/assets/vue-i18n.min.js'); ?>"></script>
  <script src="<?php echo base_url('vue-app/assets/axios.min.js'); ?>"></script>
  <script>
    <?php echo $this->load->view('editor_common/global-site-header-component.js', null, true); ?>
    <?php echo $this->load->view('editor_common/global-sidebar-component.js', null, true); ?>
    <?php if (!empty($before_mount_scripts)): ?>
      <?php echo $before_mount_scripts; ?>
    <?php endif; ?>

    (function () {
      var messages = <?php echo json_encode(isset($translations) ? $translations : get_instance()->lang->language, JSON_HEX_APOS | JSON_HEX_TAG); ?>;
      var i18n = new VueI18n({
        locale: 'default',
        messages: { default: messages }
      });
      var vuetify = new Vuetify({
        theme: {
          themes: {
            light: {
              primary: '#526bc7',
              'primary-dark': '#0c1a4d',
              error: '#b42318',
              warning: '#b54708',
              info: '#526bc7',
              success: '#067647'
            }
          }
        }
      });
      new Vue({ el: '#app', i18n: i18n, vuetify: vuetify });
    })();
  </script>
  <?php if (!empty($extra_scripts)): ?>
    <?php echo $extra_scripts; ?>
  <?php endif; ?>
</body>
</html>
