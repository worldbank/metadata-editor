<!DOCTYPE html>
<html>

<head>
    <link href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900" rel="stylesheet">
    <link href="<?php echo base_url();?>vue-app/assets/mdi.min.css" rel="stylesheet">
    <link href="<?php echo base_url();?>vue-app/assets/vuetify.min.css" rel="stylesheet">
    <link href="<?php echo base_url();?>vue-app/assets/styles.css?v=<?php echo @filemtime(FCPATH.'vue-app/assets/styles.css');?>" rel="stylesheet">

    <script src="<?php echo base_url();?>vue-app/assets/jquery.min.js"></script>
    <script src="<?php echo base_url(); ?>vue-app/assets/lodash.min.js"></script>

    <script src="<?php echo base_url();?>vue-app/assets/bootstrap.bundle.min.js"></script>
    <script src="<?php echo base_url(); ?>vue-app/assets/moment-with-locales.min.js"></script>
    <script src="<?php echo base_url(); ?>vue-app/assets/vue-i18n.js"></script>

    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, minimal-ui">

    <?php
        $user=$this->session->userdata('username');
        $this->load->library('Editor_acl');
        
        $user_info=array_merge(array(
            'username'=> $user,
            'is_logged_in'=> !empty($user),
            'is_admin'=> $this->ion_auth->is_admin(),
            'can_access_site_admin'=> $this->ion_auth->can_access_site_admin(),
            'can_access_admin_dashboard'=> $this->ion_auth->can_access_admin_dashboard(),
        ), registry_acl_user_info_flags());
        
        ?>
</head>

<body class="layout-top-nav">

    <script>
       var CI = {
        'site_url': '<?php echo site_url(); ?>',
        'base_url': '<?php echo base_url(); ?>',
        'user_info': <?php echo json_encode($user_info); ?>
        };
        window.ISO_LANGUAGES = <?php echo json_encode(isset($iso_languages) ? $iso_languages : array(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
    </script>

    <div id="app" data-app>
        <div class="wrapper">
            <v-app>
            <vue-global-site-header></vue-global-site-header>
            <global-sidebar active="codelists"></global-sidebar>
            <v-login v-model="login_dialog"></v-login>
            <page-confirm-dialog></page-confirm-dialog>
            <v-toast></v-toast>
            <router-view></router-view>
            </v-app>
        </div>
    </div>

    <script src="<?php echo base_url();?>vue-app/assets/vue.min.js"></script>
    <script src="<?php echo base_url(); ?>vue-app/assets/vue-router.min.js"></script>
    <script src="<?php echo base_url(); ?>vue-app/assets/axios.min.js"></script>
    <script src="<?php echo base_url();?>vue-app/assets/vuetify.min.js"></script>
    <script src="<?php echo base_url(); ?>vue-app/assets/session_channel.js"></script>
    <script src="<?php echo base_url(); ?>vue-app/assets/global-session-handler.js"></script>
    <script src="<?php echo base_url(); ?>vue-app/assets/global-login-plugin.js"></script>

    <script>
        // Initialize EventBus
        window.EventBus = new Vue();

        <?php
            echo $this->load->view("metadata_editor/vue-login-component.js", null, true);
            echo $this->load->view("metadata_editor/vue-toast-component.js", null, true);
            echo $this->load->view("metadata_editor/vue-page-confirm-component.js", null, true);
            echo $this->load->view("metadata_editor/vue-codelists-component.js", null, true);
            echo $this->load->view("metadata_editor/vue-codelist-edit-component.js", null, true);
            echo $this->load->view("metadata_editor/vue-codelist-view-component.js", null, true);
            echo $this->load->view("editor_common/global-site-header-component.js", null, true);
            echo $this->load->view("editor_common/global-sidebar-component.js", null, true);
        ?>

        // Define route components
        const CodelistsList = {
            template: '<div><codelists></codelists></div>'
        }

        const CodelistEdit = {
            template: '<div class="projects-page"><codelist-edit :id="$route.params.id"></codelist-edit></div>'
        }

        const CodelistView = {
            template: '<div class="projects-page"><codelist-view :id="$route.params.id"></codelist-view></div>'
        }

        // Define routes
        const routes = [
            { 
                path: '/', 
                component: CodelistsList, 
                name: 'codelists-list'
            },
            {
                path: '/view/:id',
                component: CodelistView,
                name: 'codelist-view',
                props: true
            },
            { 
                path: '/edit', 
                component: CodelistEdit, 
                name: 'codelist-create',
                props: { id: null }
            },
            { 
                path: '/edit/:id', 
                component: CodelistEdit, 
                name: 'codelist-edit',
                props: true
            }
        ]

        // Create router
        const router = new VueRouter({
            routes
        })

        const translation_messages = {
            default: <?php echo isset($translations) ? json_encode($translations,JSON_HEX_APOS) : '{}';?>
        }

        const i18n = new VueI18n({
            locale: 'default', // set locale
            messages: translation_messages, // set locale messages
        })

        const vuetify = new Vuetify({
            theme: {
            themes: {
                light: {
                    primary: '#526bc7',
                    "primary-dark": '#0c1a4d',
                    secondary: '#b0bec5',
                    accent: '#8c9eff',
                    error: '#b71c1c',
                },
            },
            },
        })

        // Use GlobalLoginPlugin for session handling
        if (typeof GlobalLoginPlugin !== 'undefined') {
            Vue.use(GlobalLoginPlugin);
        }

        vue_app = new Vue({
            el: '#app',
            i18n: i18n,
            router: router,
            vuetify: vuetify,
            data: {
                login_dialog: false
            },
            methods: {
                // Event handlers for codelist actions
                handleCodelistEdit: function(codelist) {
                    this.$router.push('/edit/' + codelist.id);
                },
                handleCodelistView: function(codelist) {
                    this.$router.push('/view/' + codelist.id);
                },
                handleCodelistCodes: function(codelist) {
                    this.$router.push('/edit/' + codelist.id + '#codes');
                },
                handleCodelistCreate: function() {
                    this.$router.push('/edit');
                },
                handleCodelistImport: function() {
                    var router = this.$router;
                    var open = function() {
                        if (typeof EventBus !== 'undefined') {
                            EventBus.$emit('codelist-sdmx-open');
                        }
                    };
                    if (router && router.currentRoute && router.currentRoute.path !== '/') {
                        router.push('/').then(function () {
                            Vue.nextTick(open);
                        });
                    } else {
                        open();
                    }
                },
                handleCodelistExport: function(codelist) {
                    if (!codelist || !codelist.id) {
                        return;
                    }
                    var base = (typeof CI !== 'undefined' && CI.site_url) ? CI.site_url.replace(/\/$/, '') : '';
                    window.open(base + '/api/codelists/export_json/' + codelist.id + '?download=1', '_blank');
                }
            },
            created: function() {
                // Listen for codelist events
                if (typeof EventBus !== 'undefined') {
                    EventBus.$on('codelist-edit', this.handleCodelistEdit);
                    EventBus.$on('codelist-view', this.handleCodelistView);
                    EventBus.$on('codelist-codes', this.handleCodelistCodes);
                    EventBus.$on('codelist-create', this.handleCodelistCreate);
                    EventBus.$on('codelist-import', this.handleCodelistImport);
                    EventBus.$on('codelist-export', this.handleCodelistExport);
                }
            },
            beforeDestroy: function() {
                // Clean up event listeners
                if (typeof EventBus !== 'undefined') {
                    EventBus.$off('codelist-edit', this.handleCodelistEdit);
                    EventBus.$off('codelist-view', this.handleCodelistView);
                    EventBus.$off('codelist-codes', this.handleCodelistCodes);
                    EventBus.$off('codelist-create', this.handleCodelistCreate);
                    EventBus.$off('codelist-import', this.handleCodelistImport);
                    EventBus.$off('codelist-export', this.handleCodelistExport);
                }
            }
        })
    </script>

    <?php $this->load->view('common/analytics'); ?>
</body>

</html>
