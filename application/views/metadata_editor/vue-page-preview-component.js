Vue.component('page-preview', {
    props: [],
    data() {
        return {};
    },
    methods: {
        downloadHtml: async function()
        {
            url=CI.base_url + '/api/editor/html/'+this.ProjectID + '?download=1';
            window.open(url);
        }
    },
    computed: {    
        ProjectID(){
            return this.$store.state.project_id;
        },
        ProjectTemplate(){
            return this.$store.state.formTemplate;
        },
        templateReady() {
            const ft = this.ProjectTemplate;
            return !!(ft && ft.template && Array.isArray(ft.template.items));
        },
        TemplateItems()
        {
            if (!this.templateReady) {
                return [];
            }
            return this.ProjectTemplate.template.items;
        },
        projectIsLoading() {
            return this.$store.state.project_isloading || this.$store.state.template_isloading;
        }
    },
    template: `
        <div class="vue-page-preview-component project-preview-metadata container-fluid pt-5 mt-5 mb-5 pb-5">
            <v-card class="page-card">
                <div class="page-card-head">
                    <h1 class="page-card-title">
                        <v-icon class="page-card-title-icon">mdi-eye-outline</v-icon>
                        {{$t('preview') || 'Preview'}}
                    </h1>
                    <div class="page-card-actions">
                        <v-btn outlined small class="page-btn" @click="downloadHtml" :disabled="!ProjectID">
                            <v-icon left small>mdi-download</v-icon>
                            HTML
                        </v-btn>
                    </div>
                </div>

                <div v-if="!templateReady && projectIsLoading" class="pa-5">
                    <div class="idsd-loading">
                        <v-progress-circular indeterminate size="20" width="2" color="primary"></v-progress-circular>
                        <span>Loading...</span>
                    </div>
                </div>

                <div v-else-if="templateReady" class="pa-5">
                    <v-form-preview
                        :items="TemplateItems"
                        title="Preview"
                    ></v-form-preview>
                </div>

                <div v-else class="pa-5">
                    <div class="page-empty-state">
                        Preview is not available until the project template has loaded.
                    </div>
                </div>
            </v-card>
        </div>
    `
});
