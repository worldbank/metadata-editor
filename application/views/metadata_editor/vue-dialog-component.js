Vue.component('vue-dialog-component', {
    props:['value'],
    data() {
        return {            
            /*{
                show:false,
                title:'',
                loading_message:'',
                message_success:'',
                message_error:'',
                is_loading:false
            }*/
        }
    }, 
    mounted: function () {
    },      
    methods: {        
    },
    computed: {
        dialog: {
            get () {
                return this.value
            },
            set (val) {
                this.$emit('input', val)
            }
        }
    },
    template: `
        <div class="vue-dialog-component">

            <!-- dialog -->
            <v-dialog v-model="dialog.show" max-width="460" persistent content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div class="page-dialog-title">{{dialog.title}}</div>
                    </div>

                    <div class="page-dialog-body">
                        <template v-if="dialog.is_loading">
                            <p class="page-dialog-help">{{dialog.loading_message}}</p>
                            <v-progress-linear indeterminate color="primary" height="3" rounded></v-progress-linear>
                        </template>

                        <div class="page-dialog-note is-success" v-if="dialog.message_success">{{dialog.message_success}}</div>
                        <div class="page-dialog-note is-error" v-if="dialog.message_error">{{dialog.message_error}}</div>
                    </div>

                    <div class="page-dialog-actions" v-if="dialog.is_loading==false">
                        <v-btn class="page-btn" outlined small @click="dialog.show=false">{{$t('close')}}</v-btn>
                    </div>
                </v-card>
            </v-dialog>
            <!-- end dialog -->
        
        </div>
    `
});

