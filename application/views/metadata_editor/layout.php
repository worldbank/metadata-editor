<v-app class="global-sidebar-app" style="position:relative;height: 100vh">

    <!--header-->
    <vue-global-site-header></vue-global-site-header>
    <global-sidebar active="projects"></global-sidebar>
    <!--end-header-->

    <alert-dialog></alert-dialog>
    <page-confirm-dialog></page-confirm-dialog>

    <!-- project header: full width above the tree and the form -->
    <?php echo $this->load->view('metadata_editor/header', array(), true); ?>

    <?php /* <div class="row no-gutters">
        <div class="col-md-3 col-xl-2 col-xs-4 "> */?>
    <splitpanes class="default-theme splitpanes splitpanes--vertical editor-split-panes" style="min-height: 100px"> 
        <pane min-size="15" max-size="35" size="20" class="editor-sidebar">
            <!--left -->

            <div class="container-fluid-x  pt-2 pb-3 editor-sidebar editor-sidebar-container" v-cloak>


            <!-- search with field filters: stays at the top while the tree scrolls -->
            <div class="sidebar-search">
                <v-text-field outlined clearable dense hide-details label="" v-model:value="tree_search" :placeholder="$t('search_fields')" :aria-label="$t('search_fields')" prepend-inner-icon="mdi-magnify" >
                    <template v-slot:append>
                        <v-menu offset-y left :close-on-content-click="false" min-width="240">
                            <template v-slot:activator="{ on, attrs }">
                                <button
                                    type="button"
                                    class="sidebar-filter-btn"
                                    :class="{ 'is-active': TreeFilters.length > 0 }"
                                    v-bind="attrs"
                                    v-on="on"
                                    :title="tLabel('filter_fields', 'Filter fields')"
                                    :aria-label="tLabel('filter_fields', 'Filter fields') + (TreeFilters.length ? ' (' + TreeFilters.length + ')' : '')"
                                >
                                    <v-icon>mdi-filter-variant</v-icon>
                                    <span v-if="TreeFilters.length" class="sidebar-filter-count">{{TreeFilters.length}}</span>
                                </button>
                            </template>
                            <v-card class="sidebar-filter-menu">
                                <div class="sidebar-filter-menu-title">{{tLabel('show_only', 'Show only')}}</div>
                                <v-checkbox dense hide-details :input-value="show_fields_mandatory" @change="toggleFields('mandatory')" :label="$t('required')" class="text-capitalize"></v-checkbox>
                                <v-checkbox dense hide-details :input-value="show_fields_recommended" @change="toggleFields('recommended')" :label="$t('recommended')" class="text-capitalize"></v-checkbox>
                                <v-checkbox dense hide-details :input-value="show_fields_empty" @change="toggleFields('empty')" :label="$t('empty')" class="text-capitalize"></v-checkbox>
                                <div class="sidebar-filter-menu-foot" v-if="TreeFilters.length">
                                    <v-btn text small color="primary" @click="clearTreeFilters">{{tLabel('clear_filters', 'Clear filters')}}</v-btn>
                                </div>
                            </v-card>
                        </v-menu>
                    </template>
                </v-text-field>

                <div class="sidebar-filter-chips" v-if="TreeFilters.length">
                    <v-chip
                        v-for="f in TreeFilters"
                        :key="f.type"
                        small
                        close
                        class="sidebar-filter-chip text-capitalize"
                        @click:close="toggleFields(f.type)"
                    >{{f.label}}</v-chip>
                </div>
            </div>

                <div class="mb-5 ml-2 pr-3 side-navigation" >

                <div class="d-flex justify-center align-center ml-3 mr-3">
                <v-progress-linear
                    v-if="ProjectIsLoading"
                    indeterminate
                    color="primary"
                    height="4"                    
                    ></v-progress-linear>
                </div>

                    <v-treeview                         
                        color="warning" 
                        v-model="tree" 
                        :active.sync="tree_active_items" 
                        @update:open="treeOnUpdate" 
                        :open.sync="initiallyOpen" 
                        :items="Items" 
                        activatable dense item-key="key" 
                        item-text="title" 
                        expand-icon="mdi-chevron-down" 
                        indeterminate-icon="mdi-bookmark-minus" 
                        on-icon="mdi-bookmark" 
                        off-icon="mdi-bookmark-outline" 
                        item-children="items">

                        <template #label="{ item }">
                            <span @click="treeClick(item)" :title="item.title" class="tree-item-label" :class="{'tree-datafile-label': item.type=='datafile'}">
                                <span v-if="item.type=='resource'">{{item.title}}</span>
                                <span v-else>
                                    <span v-if="item.is_required">{{item.title}}<span class="tree-required" :title="$t('required')"> *</span></span>
                                    <span v-else>{{item.title}}</span>
                                </span>
                            </span>
                        </template>

                        <template v-slot:prepend="{ item, open }">
                            <span v-if="item.type=='datafile'" class="tree-file-badge" :title="item.file_id">{{item.file_id}}</span>
                            <v-icon v-else-if="item.type=='section_container'">
                                {{ open ? 'mdi-dresser' : 'mdi-dresser' }}
                            </v-icon>
                            <v-icon v-else-if="item.type=='section' || item.type=='resource-dctype-group'">
                                {{ open ? 'mdi-folder-open' : 'mdi-folder' }}
                            </v-icon>
                            <v-icon v-else-if="item.type=='date' || item.display_type=='date'">
                                mdi-book-clock-outline
                            </v-icon>
                            <v-icon v-else-if="item.type=='nested_array'">
                                mdi-file-tree
                            </v-icon>
                            <v-icon v-else-if="item.type=='array'">
                                mdi-table
                            </v-icon>
                            <v-icon v-else-if="item.type=='simple_array'">
                                mdi-table-column
                            </v-icon>
                            <v-icon v-else-if="item.display_type=='dropdown' || item.display_type=='dropdown-custom'">
                                mdi-file-document
                            </v-icon>

                            <v-icon v-else-if="item.file">
                                {{ files[item.file] }}
                            </v-icon>
                            <v-icon v-else-if="item.items">
                                {{ open ? 'mdi-folder-open' : 'mdi-folder' }}
                            </v-icon>
                            <v-icon v-else>
                                {{ files['file'] }}
                            </v-icon>
                        </template>
                    </v-treeview>
                </div>
            </div>
            <!--end left-->
        
            </pane>
                
        <pane size="80" class="pane-main-content">
            <!-- right -->

            

            <div class="content-wrapper" style="margin-left:0px;">
    
                <!-- Project Lock Warning Banner -->
                <v-alert
                    v-if="ProjectIsLocked"                                        
                    border="left"
                    colored-border
                    color="deep-orange"
                    elevation="2"
                    class="ma-3"
                    icon="mdi-lock"
                    prominent
                    type="warning"
                >
                    <div v-cloak>
                        <div v-if="IsIndicatorVersion" class="ml-2">
                            <strong>{{$t('indicator_version_title')}}</strong><br>
                            {{$t('indicator_version_message')}}
                            <a :href="MainProjectUrl">{{$t('open_main_project')}}</a>
                        </div>
                        <div v-else class="ml-2">
                            <strong>{{$t('project_locked')}}</strong><br>
                            {{$t('project_locked_message')}}
                        </div>
                    </div>
                </v-alert>

                <!-- Variables need the data-layout upgrade (409 PROJECT_NEEDS_DATA_UPGRADE).
                     Reloading lands on the upgrade page, which has the Update now button. -->
                <v-alert
                    v-if="ProjectNeedsDataUpgrade"
                    border="left"
                    colored-border
                    color="deep-orange"
                    elevation="2"
                    class="ma-3"
                    icon="mdi-database-alert"
                    prominent
                    type="warning"
                >
                    <div v-cloak class="ml-2 d-flex align-center flex-wrap">
                        <div class="mr-4">
                            <strong>{{$t('project_data_upgrade_blocked_title')}}</strong><br>
                            {{$t('project_data_upgrade_needed_in_editor')}}
                        </div>
                        <v-btn small color="primary" class="mt-2" @click="reloadPage">{{$t('reload_page')}}</v-btn>
                    </div>
                </v-alert>

                <section class="content-main-container mt-3">

                    <div class="container-fluid-x">

                        <v-login v-model="login_dialog"></v-login>
                        <project-export-json-component v-model="export_json_dialog"></project-export-json-component>

                        <validation-observer ref="form" v-slot="{ invalid }">
                            <div class="container-app">
                                <keep-alive include="datafiles">
                                    <router-view :key="$route.fullPath" />
                                </keep-alive>
                            </div>

                        </validation-observer>
                    </div>
                   
                </section>
            </div>
            <!--end right-->
        </pane>
    </splitpanes>
    <?php /*</div>
    </div>*/?>

<v-toast></v-toast>
<template-apply-defaults-component v-model="apply_defaults_dialog" :key="apply_defaults_dialog_key"></template-apply-defaults-component>
</v-app>