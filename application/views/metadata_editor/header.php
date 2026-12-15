<nav class="project-header sticky-top" v-cloak>

    <div class="ph-crumbs">
        <a :href="base_url + '/editor'">{{tLabel('projects', 'Projects')}}</a>
        <v-icon small>mdi-chevron-right</v-icon>
        <span class="ph-crumb-current" :title="Title">{{Title}}</span>
    </div>

    <div class="ph-row">
        <span class="ph-type-icon">
            <img v-if="schema_icon" :src="schema_icon" alt="" width="22" height="22">
            <v-icon v-else>mdi-file-tree</v-icon>
        </span>

        <div class="ph-text">
            <h1 class="ph-title" :title="Title" dir="auto">{{Title}}</h1>
            <div class="ph-meta">
                <span class="ph-type-badge">{{ProjectTypeLabel}}</span>
                <template v-if="StudyIDNO">
                    <span class="ph-idno">{{StudyIDNO}}</span>
                    <button type="button" class="ph-copy" :title="tLabel('copy', 'Copy')" :aria-label="tLabel('copy', 'Copy') + ' IDNO'" @click="copyIdno">
                        <v-icon small>mdi-content-copy</v-icon>
                    </button>
                </template>
                <template v-if="ProjectTemplateLabel">
                    <span class="ph-sep">&middot;</span>
                    <a class="ph-template" @click.prevent="onRouterLinkClick('/')" href="#">{{ProjectTemplateLabel}}</a>
                </template>
            </div>
        </div>

    <div class="d-flex align-center project-actions" id="projectMenuBar" ref="projectMenuBar" v-show="!hideProjectSaveOnRoute">
        <template v-if="UserHasEditAccess">
            <span class="ph-save-state" :class="{ 'is-dirty': is_dirty }" role="status">
                <span class="ph-dot"></span>
                {{ is_dirty ? tLabel('unsaved_changes', 'Unsaved changes') : tLabel('saved', 'Saved') }}
            </span>

            <v-btn
                v-if="is_dirty"
                text
                :title="$t('Cancel changes')"
                @click="cancelProject"
            >
                {{$t('discard')}}
            </v-btn>

            <v-btn
                :color="is_dirty ? 'primary' : undefined"
                :outlined="!is_dirty"
                depressed
                @click="saveProject"
            >
                <v-icon left>mdi-content-save</v-icon>
                {{$t('Save')}}
            </v-btn>
        </template>
        <template v-else>
            <v-chip
                small
                outlined
                color="error"
                class="project-access-chip"
            >
                <v-icon left small>mdi-lock</v-icon>
                <span v-if="ProjectIsLocked">{{$t('locked')}}</span>
                <span v-else>{{$t('read_only')}}</span>
            </v-chip>
        </template>

        <v-btn outlined depressed @click="onRouterLinkClick('/validation-report')" :title="tLabel('validation_report', 'Validation report')">
            <v-icon left>mdi-shield-check-outline</v-icon>
            {{tLabel('validate_project', 'Validate')}}
        </v-btn>

    <template>
    <div class="text-center">
        <v-menu min-width="600px">
        <template v-slot:activator="{ on, attrs }">

            <v-btn
                v-bind="attrs"
                v-on="on"
                outlined
                depressed
                class="ph-more"
                :aria-label="tLabel('more_actions', 'More actions')"
                :title="tLabel('more_actions', 'More actions')"
            >
                <v-icon>mdi-dots-horizontal</v-icon>
            </v-btn>

        </template>

        <v-card>
        <v-container>
            <v-row>
                <v-col cols="6">
                    <v-list dense>
                    <v-subheader>{{$t('Project')}}</v-subheader>
                        <v-list-item-group       
                            color="primary"
                        >
                            <v-list-item @click="onRouterLinkClick('/project-package')">
                            <v-list-item-icon>
                                <v-icon>mdi-package-down</v-icon>
                            </v-list-item-icon>
                            <v-list-item-title>
                                <?php echo t("export_package_zip"); ?>
                            </v-list-item-title>
                            </v-list-item>
                            
                            <v-list-item v-if="dataset_type=='survey' || dataset_type=='microdata'" @click="onLinkClick(base_url + '/api/editor/ddi/' + dataset_id)">
                                <v-list-item-icon>
                                    <v-icon>mdi-file</v-icon>
                                </v-list-item-icon>
                                <v-list-item-title>                                    
                                    <?php echo t("export_ddi"); ?>
                                </v-list-item-title>
                            </v-list-item>
                            <v-list-item v-if="dataset_type=='geospatial'" @click="onLinkClick(base_url + '/api/editor/iso19139/' + dataset_id+'?download=true')">
                                <v-list-item-icon>
                                    <v-icon>mdi-file-xml-box</v-icon>
                                </v-list-item-icon>
                                <v-list-item-title>                                    
                                    <?php echo t("export_iso19139"); ?>
                                </v-list-item-title>
                            </v-list-item>
                            <v-list-item v-if="dataset_type=='geospatial'" @click="onLinkClick(base_url + '/api/editor/iso19110/' + dataset_id+'?download=true')">
                                <v-list-item-icon>
                                    <v-icon>mdi-file-xml-box</v-icon>
                                </v-list-item-icon>
                                <v-list-item-title>                                    
                                    <?php echo t("export_iso19110"); ?>
                                </v-list-item-title>
                            </v-list-item>
                            <v-list-item @click="export_json_dialog=true">
                                <v-list-item-icon>
                                    <v-icon>mdi-file</v-icon>
                                </v-list-item-icon>
                                <v-list-item-title>
                                    <?php echo t("export_json"); ?>
                                </v-list-item-title>
                            </v-list-item>

                            <v-list-item v-if="dataset_type=='indicator'" @click="onLinkClick(base_url + '/api/sdmx/msd/?template_uid=' + projectTemplateUID)">
                                <v-list-item-icon>
                                    <v-icon>mdi-file</v-icon>
                                </v-list-item-icon>
                                <v-list-item-title>                                    
                                    <?php echo t("Export MSD (SDMX/XML 3.0)"); ?>
                                </v-list-item-title>
                            </v-list-item>

                            <v-list-item v-if="dataset_type=='indicator'" @click="onLinkClick(base_url + '/api/sdmx/metadatasetreport/' + dataset_id)">
                                <v-list-item-icon>
                                    <v-icon>mdi-file</v-icon>
                                </v-list-item-icon>
                                <v-list-item-title>                                    
                                    <?php echo t("Export MetadataSet (SDMX/JSON 3.0)"); ?>
                                </v-list-item-title>
                            </v-list-item>

                            <v-list-item v-if="dataset_type=='indicator'" @click="onRouterLinkClick('/sdmx-csv-export')">
                                <v-list-item-icon>
                                    <v-icon>mdi-file-document-arrow-right-outline</v-icon>
                                </v-list-item-icon>
                                <v-list-item-title>                                    
                                    <?php echo t("Export SDMX CSV"); ?>
                                </v-list-item-title>
                            </v-list-item>



                            <v-list-item @click="onRouterLinkClick('/publish')">
                                <v-list-item-icon>
                                    <v-icon>mdi-arrow-top-right-thick</v-icon>
                                </v-list-item-icon>
                                <v-list-item-title>
                                    {{$t('publish_to_catalog')}}
                                </v-list-item-title>
                            </v-list-item>
                            <v-list-item @click="onRouterLinkClick('/generate-pdf')">
                            <v-list-item-icon>
                                <v-icon>mdi-file-pdf-box</v-icon>
                            </v-list-item-icon>
                            <v-list-item-title>
                                <?php echo t("pdf_documentation"); ?>
                            </v-list-item-title>
                            </v-list-item>                             
                            <v-list-item @click="onRouterLinkClick('/change-log')">
                                <v-list-item-icon>
                                    <v-icon>mdi-content-copy</v-icon>
                                </v-list-item-icon>
                                <v-list-item-title>
                                    {{$t('Change log')}}
                                </v-list-item-title>
                            </v-list-item>
                            <v-list-item v-if="translationsFeatureEnabled" @click="onRouterLinkClick('/translations')">
                                <v-list-item-icon>
                                    <v-icon>mdi-translate</v-icon>
                                </v-list-item-icon>
                                <v-list-item-title>
                                    {{$t('Translations')}}
                                </v-list-item-title>
                            </v-list-item>
                            <v-list-item v-if="issuesFeatureEnabled" @click="onRouterLinkClick('/issues')">
                                <v-list-item-icon>
                                    <v-icon>mdi-alert-circle-outline</v-icon>
                                </v-list-item-icon>
                                <v-list-item-title>
                                    {{$t('Issues')}}
                                </v-list-item-title>
                            </v-list-item>
                            <v-list-item @click="onRouterLinkClick('/files')">
                                <v-list-item-icon>
                                    <v-icon>mdi-folder-open</v-icon>
                                </v-list-item-icon>
                                <v-list-item-title>
                                    {{$t('file_manager')}}
                                </v-list-item-title>
                            </v-list-item>
                        </v-list-item-group>
                    </v-list>
                </v-col>
                <v-col cols="6">
                    
                    <v-list dense>
                        <v-subheader v-if="UserHasEditAccess">{{$t('Metadata')}}</v-subheader>
                        <v-list-item-group color="primary">
                        
                        <v-list-item v-if="UserHasEditAccess" @click="templateApplyDefaults">
                            <v-list-item-icon>
                                <v-icon>mdi-checkbox-multiple-marked-circle</v-icon>
                            </v-list-item-icon>
                            <v-list-item-title>                            
                                <?php echo t("apply_template_defaults"); ?>                            
                            </v-list-item-title>
                        </v-list-item>
                        <v-list-item v-if="UserHasEditAccess" @click="onRouterLinkClick('/import')">
                            <v-list-item-icon>
                                <v-icon>mdi-import</v-icon>
                            </v-list-item-icon>
                            <v-list-item-title>                            
                                <?php echo t("import_project_metadata"); ?>                            
                            </v-list-item-title>
                        </v-list-item>
                        <v-list-item v-if="UserHasEditAccess" @click="onRouterLinkClick('/external-resources/import')">
                            <v-list-item-icon>
                                <v-icon>mdi-file-import</v-icon>
                            </v-list-item-icon>
                            <v-list-item-title>
                                <?php echo t("import_external_resources"); ?>
                            </v-list-item-title>
                        </v-list-item>                                                
                        </v-list-item-group>

                        <v-subheader><?php echo t("external_resources"); ?> </v-subheader>
                        <v-list-item-group       
                            color="primary"
                        >
                        <v-list-item @click="onLinkClick(base_url + '/api/resources/rdf/' + dataset_id)">
                            <v-list-item-icon>
                                <v-icon>mdi-file</v-icon>
                            </v-list-item-icon>
                            <v-list-item-title>
                                {{$t('export_rdf_xml')}}
                            </v-list-item-title>
                        </v-list-item>
                        <v-list-item @click="onLinkClick(base_url + '/api/resources/' + dataset_id)">
                            <v-list-item-icon>
                                <v-icon>mdi-file</v-icon>
                            </v-list-item-icon>
                            <v-list-item-title>
                                {{$t('export_rdf_json')}}
                            </v-list-item-title>
                        </v-list-item>
                        </v-list-item-group>

                    </v-list>
                </v-col>
            </v-row>

        </v-container>
        </v-card>

        
        </v-menu>
    </div>
    </template>

        <v-btn color="primary" depressed @click="onRouterLinkClick('/publish')">
            <v-icon left>mdi-arrow-top-right-thick</v-icon>
            {{tLabel('publish', 'Publish')}}
        </v-btn>
    </div>
    </div>

</nav>