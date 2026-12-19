//v-login
Vue.component('v-login', {
    props: ['value'],
    data() {
        return {
            is_logged_in: false,
            is_loading: false,
            login_error: {}
        }
    },
    mounted:function(){
        this.isLoggedIn();
        document.addEventListener("visibilitychange", this.isLoggedIn);
    },
    methods: {
        loginRedirect: function() {
            
            
            if (window.GlobalSessionHandler) {
                window.GlobalSessionHandler.openLoginPopup();
            } else {
                // fallback
                let url = CI.site_url + '/auth/login?mode=popup';
                const w = 500, h = 600;
                const left = (screen.width - w) / 2;
                const top = (screen.height - h) / 2;
                window.open(url, 'loginPopup', `width=${w},height=${h},left=${left},top=${top},resizable=yes,scrollbars=yes`);
            }
        },
        closeDialog: function() {
            this.$emit('input', false);
            if (window.GlobalSessionHandler) {
                window.GlobalSessionHandler.closeLoginDialog();
            }
        },
        isLoggedIn: function() {
            if (this.is_loading) {
                return;
            }

            this.is_loading = true;
            let url = CI.site_url + '/api/editor/is_connected';
            vm = this;
            console.log("checking isLoggedIn");
            axios.get(url)
                .then(function(response) {
                    vm.is_logged_in = true;
                    vm.is_loading = false;
                    // Close dialog if logged in
                    if (vm.is_logged_in && vm.value) {
                        vm.closeDialog();
                    }
                })
                .catch(function(response) {
                    vm.is_logged_in = false;
                    vm.is_loading = false;
                });
        }
    },    
    watch: {
        /*is_logged_in: function() {
            if (this.is_logged_in) {
                this.$emit('input', false);
            }
        }*/
    },
    template: `
        <div class="v-login">
            <v-dialog
                v-model="value"
                persistent
                max-width="460"
                content-class="page-dialog"
            >
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{$t('login')}}</h2>
                        <v-btn icon small class="page-dialog-close" @click="$emit('input', false)">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>
                    <template v-if="is_logged_in">
                        <div class="page-dialog-body">
                            <v-alert type="success" dense text class="mb-0">{{$t('you_are_logged_in')}}</v-alert>
                        </div>
                        <div class="page-dialog-actions">
                            <v-btn color="primary" small depressed class="page-btn page-btn-primary" @click="closeDialog">{{$t("close")}}</v-btn>
                        </div>
                    </template>
                    <template v-else>
                        <div class="page-dialog-body">
                            <v-alert type="warning" dense text class="mb-0">{{$t('session_expired_warning')}}</v-alert>
                            <v-alert v-if="login_error.data" type="error" dense text class="mt-3 mb-0">{{login_error.data.message}}</v-alert>
                        </div>
                        <div class="page-dialog-actions">
                            <v-btn outlined small class="page-btn" @click="$emit('input', false)">{{$t('cancel') || 'Cancel'}}</v-btn>
                            <v-btn color="primary" small depressed class="page-btn page-btn-primary" @click="loginRedirect">
                                <v-icon left small>mdi-open-in-new</v-icon>{{$t('login_opens_new_tab')}}
                            </v-btn>
                        </div>
                    </template>
                </v-card>
            </v-dialog>
        </div>
    `
});


