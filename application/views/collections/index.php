<!DOCTYPE html>
<html>

<head>
    <link rel="icon" href="<?php echo base_url();?>favicon.ico">
    <link href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900" rel="stylesheet">
    <link href="<?php echo base_url();?>vue-app/assets/mdi.min.css" rel="stylesheet">
    <link href="<?php echo base_url();?>vue-app/assets/vuetify.min.css" rel="stylesheet">
    <link href="<?php echo base_url();?>vue-app/assets/bootstrap.min.css" rel="stylesheet" >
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
    </script>

    <div id="app" data-app>


        <div class="wrapper">
            <v-app>
            <?php //echo $this->load->view('editor_common/global-header', null, true); ?>
            <vue-global-site-header></vue-global-site-header>
            <global-sidebar active="collections"></global-sidebar>
            <v-login v-model="login_dialog"></v-login>
            <alert-dialog></alert-dialog>
            <page-confirm-dialog></page-confirm-dialog>
            <v-toast></v-toast>
            <router-view :key="$route.path"></router-view>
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
        <?php
            echo $this->load->view("metadata_editor/vue-login-component.js", null, true);
            echo $this->load->view("vue/vue-global-eventbus.js", null, true);
            echo $this->load->view("vue/vue-alert-dialog-component.js", null, true);
            echo $this->load->view("metadata_editor/vue-toast-component.js", null, true);
            echo $this->load->view("project/short-date.js", null, true);
            echo $this->load->view("collections/vue-collections-component.js", null, true);
            echo $this->load->view("collections/collection-dialog-mixin.js", null, true);
            echo $this->load->view("collections/vue-collection-picker-component.js", null, true);
            echo $this->load->view("collections/vue-edit-collection-component.js", null, true);
            echo $this->load->view("collections/vue-delete-collection-component.js", null, true);
            echo $this->load->view("project/user-initials.js", null, true);
            echo $this->load->view("metadata_editor/vue-page-confirm-component.js", null, true);
            echo $this->load->view("collections/collection-roles.js", null, true);
            echo $this->load->view("collections/vue-add-members-component.js", null, true);
            echo $this->load->view("collections/vue-manage-users-component.js", null, true);
            echo $this->load->view("collections/vue-copy-collection-component.js", null, true);
            echo $this->load->view("collections/vue-move-collection-component.js", null, true);
            echo $this->load->view("editor_common/global-site-header-component.js", null, true);
            echo $this->load->view("editor_common/global-sidebar-component.js", null, true);
        ?>


        // 1. Define route components.
        // These can be imported from other files
        const Home = {
            template: '<div><vue-collections-component/></div>'
        }

        const EditCollection = {
            template: '<div><vue-edit-collection v-on:update-access="updateAccess"/></div>'
        }

        const ManageAccess = {
            template: '<div><vue-collection-access-manager/></div>'
        }

        // 2. Define some routes
        // Each route should map to a component. The "component" can
        // either be an actual component constructor created via
        // `Vue.extend()`, or just a component options object.
        // We'll talk about nested routes later.
        const routes = [
            { path: '/edit/:id', component: EditCollection, name:"edit" },
            { path: '/manage-users/:id', component: ManageAccess, name:"manage-access" },
            {
                path: '*',
                component: Home,
                name:"home"
            }
        ]

        // 3. Create the router instance and pass the `routes` option
        // You can pass in additional options here, but let's
        // keep it simple for now.
        const router = new VueRouter({
            routes // short for `routes: routes`
        })

        const translation_messages = {
            default: <?php echo json_encode($translations,JSON_HEX_APOS);?>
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
            }
        })
    </script>

    <?php $this->load->view('common/analytics'); ?>
</body>

</html>