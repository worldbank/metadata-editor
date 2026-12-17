<!DOCTYPE html>
<html>

<head>
  <link rel="icon" href="<?php echo base_url();?>favicon.ico">
  <link href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/mdi.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/vuetify.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/bootstrap.min.css" rel="stylesheet" >

  <script src="<?php echo base_url();?>vue-app/assets/jquery.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/bootstrap.bundle.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/moment-with-locales.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vue-i18n.min.js"></script>

  <link href="<?php echo base_url();?>vue-app/assets/styles.css?v=<?php echo @filemtime(FCPATH.'vue-app/assets/styles.css');?>" rel="stylesheet">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, minimal-ui">


<?php
  $user_info = build_editor_user_info();
?>


</head>

<style>  
  table th {
    white-space: nowrap;
  }

  /*v-tree spacing */
  .v-treeview-node__root {
    height: auto;
    min-height: 30px;
  }

  .v-treeview-node.v-treeview-node--leaf {
    margin-left: 14px;
  }  
</style>

<body class="layout-top-nav">

  <script>
    var CI = {
      'site_url': '<?php echo site_url(); ?>',
      'base_url': '<?php echo base_url(); ?>',
      'user_info': <?php echo json_encode($user_info); ?>
    };

    function siteApiUrl(path) {
      path = String(path || '').replace(/^\//, '');
      return CI.site_url.replace(/\/?$/, '/') + path;
    }
  </script>

  <div id="app" data-app >    
    <v-app >
      <v-login v-model="login_dialog"></v-login>

    <alert-dialog></alert-dialog>
    <confirm-dialog></confirm-dialog>
    <page-confirm-dialog></page-confirm-dialog>
    <v-toast></v-toast>

    <div class="wrapper">

      <vue-global-site-header></vue-global-site-header>
      <global-sidebar active="projects"></global-sidebar>


      <div class="content-wrapperx" v-cloak>
        <section class="content">

          <div class="container-fluid projects-page">

            <div class="projects-head">
              <h1 class="projects-title">{{$t("projects")}}</h1>
              <v-btn class="page-btn" small outlined @click="openImportDialog">
                <v-icon small left>mdi-upload</v-icon>{{$t("import")}}
              </v-btn>
              <v-btn class="page-btn page-btn-primary" small depressed color="primary" @click="dialog_create_project=true">
                <v-icon small left>mdi-plus</v-icon>{{$t("create_project")}}
              </v-btn>
            </div>

            <vue-user-filter v-model="dialog_user_filter" @apply="onApplyUserFilter"></vue-user-filter>
            <vue-tag-filter v-model="dialog_tag_filter" @apply="onApplyTagFilter"></vue-tag-filter>

            <div class="projects-tabs" role="group" :aria-label="$t('ownership')">
              <button v-for="tab in ownershipTabs" :key="tab.value" type="button" class="projects-tab"
                :class="{'is-on': ownership === tab.value}" :aria-pressed="String(ownership === tab.value)" @click="showOwnership(tab.value)">{{ tab.text }}</button>
            </div>

            <div class="projects-toolbar">
              <div class="projects-search">
                <v-icon small>{{ is_searching ? 'mdi-loading mdi-spin' : 'mdi-magnify' }}</v-icon>
                <input type="text" dir="auto" v-model="search_keywords" :placeholder="$t('search')" :aria-label="$t('search')"
                  @input="onSearchInput" @keyup.enter="search">
                <button v-if="search_keywords" type="button" class="projects-search-clear" :title="$t('clear')" :aria-label="$t('clear')" @click="clearSearch">
                  <v-icon small>mdi-close</v-icon>
                </button>
              </div>

              <v-menu v-for="(facet_values, facet_key) in filterFacets" :key="facet_key"
                offset-y nudge-bottom="4" :close-on-content-click="false" content-class="projects-filter-menu"
                :value="facet_menu === facet_key"
                @input="facet_menu = $event ? facet_key : null">
                <template v-slot:activator="{ on, attrs }">
                  <button type="button" class="projects-filter" :class="{'is-on': facetSelected(facet_key).length}" v-bind="attrs" v-on="on">
                    <span>{{ $t(facet_key) }}</span>
                    <span v-if="facetSelected(facet_key).length" class="projects-filter-count">{{ facetSelected(facet_key).length }}</span>
                    <v-icon small>mdi-chevron-down</v-icon>
                  </button>
                </template>

                <div class="projects-filter-panel" :class="{'is-wide': facet_key === 'collection'}">
                  <div class="projects-filter-head">
                    <span>{{ $t(facet_key) }}</span>
                    <button v-if="facetSelected(facet_key).length" type="button" class="projects-link" @click="clearFacet(facet_key)">{{ $t('clear') }}</button>
                  </div>

                  <template v-if="facet_key === 'collection'">
                    <div v-if="!facet_values || !facet_values.length" class="projects-filter-empty">{{ $t('no_collections_available') }}</div>
                    <template v-else>
                      <div class="projects-segment" role="group" :aria-label="$t('collection')">
                        <button type="button" :class="{'is-on': !exclude_collections_filter}" :aria-pressed="String(!exclude_collections_filter)" @click="exclude_collections_filter = false">{{ $t('collections_include') }}</button>
                        <button type="button" :class="{'is-on': exclude_collections_filter}" :aria-pressed="String(exclude_collections_filter)" @click="exclude_collections_filter = true">{{ $t('collections_exclude') }}</button>
                      </div>
                      <div class="projects-search">
                        <v-icon small>mdi-magnify</v-icon>
                        <input type="text" dir="auto" v-model="collection_search" :placeholder="$t('filter_collections')" :aria-label="$t('filter_collections')">
                        <button v-if="collection_search" type="button" class="projects-search-clear" :title="$t('clear')" :aria-label="$t('clear')" @click="collection_search = ''">
                          <v-icon small>mdi-close</v-icon>
                        </button>
                      </div>
                      <div class="projects-filter-tree">
                        <v-treeview
                          :items="facet_values"
                          :search="collection_tree_search"
                          :open.sync="collection_tree_open"
                          item-children="items"
                          item-key="id"
                          item-text="title"
                          v-model="search_filters[facet_key]"
                          selectable
                          selected-color="primary"
                          selection-type="independent"
                          dense
                        >
                          <template v-slot:label="{ item }">
                            <span class="projects-option-row">
                              <span class="projects-ellipsis" :title="item.title">{{ item.title }}</span>
                              <span v-if="item.projects" class="projects-count">{{ item.projects }}</span>
                            </span>
                          </template>
                        </v-treeview>
                      </div>
                    </template>
                  </template>

                  <template v-else>
                    <div v-if="facet_values && facet_values.length" class="projects-filter-options">
                      <label v-for="facet in facet_values" :key="facet.id" class="projects-option">
                        <input type="checkbox" v-model="search_filters[facet_key]" :value="facet.id">
                        <span class="projects-option-row">
                          <span class="projects-ellipsis" :title="facetLabel(facet_key, facet)">{{ facetLabel(facet_key, facet) }}</span>
                          <span v-if="facet.count !== undefined" class="projects-count">{{ facet.count }}</span>
                        </span>
                      </label>
                    </div>
                    <div v-else-if="facet_key !== 'tags' && facet_key !== 'users_filter'" class="projects-filter-empty">N/A</div>

                    <v-btn v-if="facet_key === 'tags'" class="page-btn" small outlined block @click="openTagFilterDialog">
                      <v-icon small left>mdi-tag-plus-outline</v-icon>{{$t('add_tag')}}
                    </v-btn>
                    <v-btn v-if="facet_key === 'users_filter'" class="page-btn" small outlined block @click="openUserFilterDialog">
                      <v-icon small left>mdi-account-plus-outline</v-icon>{{$t('add_user')}}
                    </v-btn>
                  </template>
                </div>
              </v-menu>

              <v-menu offset-y left nudge-bottom="4">
                <template v-slot:activator="{ on, attrs }">
                  <button type="button" class="projects-filter projects-sort" :aria-label="$t('sort_by') + ': ' + sortLabel" v-bind="attrs" v-on="on">
                    <v-icon small>mdi-sort</v-icon>
                    <span>{{ sortLabel }}</span>
                    <v-icon small>mdi-chevron-down</v-icon>
                  </button>
                </template>
                <v-list dense class="datafiles-menu">
                  <v-list-item v-for="option in sort_by_options" :key="option.value" @click="sort_by = option.value">
                    <v-list-item-title>{{ option.text }}</v-list-item-title>
                    <v-icon v-if="sort_by === option.value" small color="primary" class="ml-3">mdi-check</v-icon>
                  </v-list-item>
                </v-list>
              </v-menu>
            </div>

            <div v-if="activeFilters.length" class="projects-active">
              <span v-for="filter in activeFilters" :key="filter.key + '-' + filter.id" class="projects-active-chip">
                <span class="projects-ellipsis" :title="filter.title">{{ filter.text }}</span>
                <button type="button" :title="$t('remove')" :aria-label="$t('remove') + ' ' + filter.text" @click="removeFilter(filter.key, filter.index)"><v-icon x-small>mdi-close</v-icon></button>
              </span>
              <button type="button" class="projects-link" @click="clearFilters">{{ $t('clear_filters') }}</button>
            </div>

            <div class="projects-errors" v-if="errors && errors.length>0">
              <div><strong>{{$t('error')}}:</strong> <a href="<?php echo site_url('editor');?>">{{$t('refresh_page')}}</a></div>
              <div v-for="error in errors">{{error}}</div>
            </div>

            <v-card class="page-card projects-card">
              <div v-if="is_loading" class="page-empty-state">
                <v-progress-circular indeterminate color="primary"></v-progress-circular>
                <div>{{$t('loading_projects')}}</div>
              </div>

              <div v-else-if="!Projects || projects.found<1" class="page-empty-state">
                <v-icon size="40">mdi-folder-search-outline</v-icon>
                <div>{{$t('no_projects_found')}}</div>
                <v-btn v-if="activeFilters.length" class="page-btn" small outlined @click="clearFilters">{{$t('clear_filters')}}</v-btn>
              </div>

              <template v-else>
                <div class="projects-table-wrap" :class="{'is-updating': is_searching}">
                  <table class="table page-table projects-table">
                    <thead>
                      <tr>
                        <th class="projects-col-check"><input type="checkbox" :checked="pageSelection === 'all'" :indeterminate.prop="pageSelection === 'some'" @change="toggleProjectSelection($event.target.checked)" :aria-label="$t('select_all')" /></th>
                        <th class="projects-col-title">
                          <span class="sr-only">{{$t('title')}}</span>
                          <div class="projects-batch">
                            <v-menu offset-y nudge-bottom="4" :disabled="!selected_projects.length">
                              <template v-slot:activator="{ on, attrs }">
                                <button type="button" class="projects-batch-button" :disabled="!selected_projects.length" v-bind="attrs" v-on="on">
                                  {{$t('batch_actions')}}<v-icon small>mdi-chevron-down</v-icon>
                                </button>
                              </template>
                              <v-list dense class="datafiles-menu">
                                <v-list-item @click="addProjectsToCollection">
                                  <v-list-item-icon><v-icon small>mdi-folder-plus-outline</v-icon></v-list-item-icon>
                                  <v-list-item-title>{{$t('add_to_collection')}}</v-list-item-title>
                                </v-list-item>
                                <v-list-item @click="transferSelectedProjects">
                                  <v-list-item-icon><v-icon small>mdi-account-switch-outline</v-icon></v-list-item-icon>
                                  <v-list-item-title>{{$t('transfer_ownership')}}</v-list-item-title>
                                </v-list-item>
                                <v-list-item v-if="selected_projects.length === 2" @click="compareSelectedProjects">
                                  <v-list-item-icon><v-icon small>mdi-compare</v-icon></v-list-item-icon>
                                  <v-list-item-title>{{$t('compare_projects')}}</v-list-item-title>
                                </v-list-item>
                              </v-list>
                            </v-menu>
                            <template v-if="selected_projects.length">
                              <span class="projects-batch-count" aria-live="polite">{{ $t('n_files_selected', {count: selected_projects.length}) }}</span>
                              <button type="button" class="projects-link" @click="clearSelection">{{$t('clear')}}</button>
                            </template>
                          </div>
                        </th>
                        <th class="projects-col-owner">{{$t('owner')}}</th>
                        <th class="projects-col-shared">{{$t('shared_with')}}</th>
                        <th class="projects-col-changed">{{$t('modified')}}</th>
                        <th class="projects-col-actions"></th>
                      </tr>
                    </thead>
                    <tbody>
                      <template v-for="project in Projects">
                        <tr :key="project.id" :class="{'is-selected': selected_projects.indexOf(project.id) !== -1, 'has-versions-open': project.versions_show && project.versions && project.versions.length>0}">
                          <td><input type="checkbox" v-model="selected_projects" :value="project.id" @click="checkboxOnClick" :aria-label="project.title" /></td>
                          <td>
                            <div class="projects-item">
                              <div class="projects-thumb" :class="{'has-image': project.thumbnail && !project.thumbnail_failed}">
                                <img v-if="project.thumbnail && !project.thumbnail_failed" key="thumbnail" :src="'<?php echo site_url('api/editor/thumbnail'); ?>/' + project.id" alt="" @error="$set(project, 'thumbnail_failed', true)">
                                <img v-else-if="schemaIcon(project.type)" key="icon" class="projects-thumb-icon" :src="schemaIcon(project.type)" alt="">
                                <v-icon v-else>mdi-file-tree</v-icon>
                              </div>
                              <div class="projects-item-text">
                                <a class="projects-item-title" dir="auto" :href="projectEditUrl(project.id)" :title="project.title" @click.prevent="EditProject(project.id)">{{ project.title && project.title.length>1 ? project.title : $t('untitled') }}</a>
                                <div class="projects-item-sub">
                                  <span>{{ typeLabel(project.type) }}</span>
                                  <span v-if="project.idno" class="projects-idno projects-ellipsis" :title="project.idno">{{ project.idno }}</span>
                                  <span v-if="projectSubInfo(project)">{{ projectSubInfo(project) }}</span>
                                </div>

                                <div class="projects-chips" v-if="hasChips(project)">
                                  <button v-if="project.versions && project.versions.length>0" type="button" class="projects-chip is-versions"
                                    :aria-expanded="String(!!project.versions_show)" @click="toggleRevisions(project.id)">
                                    <v-icon x-small>mdi-content-copy</v-icon>{{ versionsLabel(project.versions) }}
                                    <v-icon x-small>{{ project.versions_show ? 'mdi-chevron-up' : 'mdi-chevron-down' }}</v-icon>
                                  </button>
                                  <template v-if="project.collections && project.collections.length>0">
                                    <button v-for="collection in project.collections.slice(0, 3)" :key="'c' + collection.id" type="button" class="projects-chip is-collection"
                                      :title="$t('collection') + ': ' + collectionPath(collection)" @click="manageProjectCollections(project.id)">
                                      <v-icon x-small>mdi-folder-outline</v-icon><span class="projects-ellipsis">{{collection.title}}</span>
                                    </button>
                                    <button v-if="project.collections.length>3" type="button" class="projects-chip is-collection" @click="manageProjectCollections(project.id)">+{{project.collections.length-3}} {{$t('more')}}</button>
                                  </template>
                                  <template v-if="project.tags && project.tags.length>0">
                                    <button v-for="(tag, idx) in project.tags.slice(0, 5)" :key="'t' + idx" type="button" class="projects-chip"
                                      :title="$t('tags') + ': ' + tag.tag" @click="manageProjectTags(project.id)">
                                      <v-icon x-small>mdi-tag-outline</v-icon><span class="projects-ellipsis">{{tag.tag}}</span>
                                    </button>
                                    <button v-if="project.tags.length>5" type="button" class="projects-chip" @click="manageProjectTags(project.id)">+{{project.tags.length-5}} {{$t('more')}}</button>
                                  </template>
                                </div>
                              </div>
                            </div>
                          </td>
                          <td class="projects-col-owner">
                            <div class="projects-ellipsis" :title="$t('owner') + ': ' + project.owner_name">{{project.owner_name}}</div>
                          </td>
                          <td class="projects-col-shared">
                            <button v-if="project.collaborators" type="button" class="projects-people" :title="collaboratorsTitle(project)" :aria-label="collaboratorsTitle(project)" @click="viewAccessPermissions(project.id)">
                              <span v-for="(user, idx) in project.collaborators.users" :key="idx" class="ov-avatar">{{ userInitials(user) }}</span>
                              <span v-if="project.collaborators.total > project.collaborators.users.length" class="projects-people-more">+{{ project.collaborators.total - project.collaborators.users.length }}</span>
                            </button>
                            <span v-else class="projects-not-shared">–</span>
                          </td>
                          <td class="projects-col-changed">
                            <div :title="momentDateTime(project.changed)">{{momentShortDate(project.changed)}}</div>
                            <div v-if="project.changed_by_name" class="projects-changed-by projects-ellipsis" :title="$t('last_modified_by') + ': ' + project.changed_by_name">{{project.changed_by_name}}</div>
                          </td>
                          <td class="projects-col-actions">
                            <v-btn small icon :title="$t('More options')" :aria-label="$t('More options') + ': ' + project.title" aria-haspopup="menu" @click.stop.prevent="showProjectMenu($event, project.id)">
                              <v-icon>mdi-dots-vertical</v-icon>
                            </v-btn>
                          </td>
                        </tr>
                        <tr v-if="project.versions && project.versions.length>0 && project.versions_show" :key="project.id + '-versions'" class="projects-versions-row" :class="{'is-selected': selected_projects.indexOf(project.id) !== -1}">
                          <td></td>
                          <td colspan="5">
                            <vue-list-revisions :revisions="project.versions" v-on:edit-project="EditProject($event)" v-on:delete-project="DeleteProjectRevision($event)" ></vue-list-revisions>
                          </td>
                        </tr>
                      </template>
                    </tbody>
                  </table>
                </div>

                <div class="projects-foot">
                  <span>{{$t("showing_range_of_n", { row: parseInt(projects.offset) +1, page_size: parseInt(projects.offset + projects.projects.length), total:projects.total })}}</span>
                  <v-pagination v-if="PaginationTotalPages > 1" class="projects-pagination" v-model="pagination_page" :length="PaginationTotalPages" :total-visible="7" @input="PaginatePage"></v-pagination>
                </div>
              </template>
            </v-card>

          </div>
        </section>
      </div>

    </div>

    <vue-transfer-ownership v-model="dialog_transfer_ownership" v-bind="dialog_transfer_ownership_options" v-on:transfer-ownership="onOwnershipTransferred">
    </vue-transfer-ownership>
    
    <vue-project-access-dialog v-model="dialog_access_project" v-bind="dialog_access_options">
    </vue-project-access-dialog>

    <vue-project-share v-model="dialog_share_project" v-bind="dialog_share_options" v-on:access-changed="loadProjects">
    </vue-project-share>

    <vue-collection-share v-model="dialog_share_collection" v-bind="dialog_share_collection_options" v-on:share-with-collection="OnAddProjectsToCollection">
    </vue-collection-share>

    <vue-collection-remove-dialog v-model="dialog_manage_collections" v-bind="dialog_manage_collections_options" v-on:collection-removed="loadProjects">
    </vue-collection-remove-dialog>

    <vue-project-tags-manage-dialog v-model="dialog_manage_tags" v-bind="dialog_manage_tags_options" v-on:tags-updated="loadProjects">
    </vue-project-tags-manage-dialog>

    <vue-create-revision-dialog v-model="dialog_project_revision" v-bind="dialog_project_revision_options" v-on:revision-created="loadProjects" :key="dialog_project_revision_key">
    </vue-create-revision-dialog>

    <vue-duplicate-project-dialog v-model="dialog_duplicate_project" v-bind="dialog_duplicate_project_options" v-on:project-duplicated="search" :key="dialog_duplicate_project_key">
    </vue-duplicate-project-dialog>


    

    <v-dialog v-model="dialog_create_project" max-width="560" scrollable content-class="page-dialog">
      <v-card class="page-card">
        <div class="page-dialog-head">
          <div class="page-dialog-title">{{$t("create_project")}}</div>
          <v-btn icon small @click="dialog_create_project = false" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
        </div>
        <div class="page-dialog-body">
          <p class="page-dialog-help">{{$t("select_project_type")}}</p>
          <div class="projects-types">
            <button v-for="s in schemas" :key="s.uid" type="button" class="projects-type" @click="createProject(s.uid)">
              <img v-if="schemaIcon(s.uid)" :src="schemaIcon(s.uid)" alt="">
              <v-icon v-else>mdi-file-tree</v-icon>
              <span>{{ getSchemaLabel(s) }}</span>
            </button>
          </div>
        </div>
      </v-card>
    </v-dialog>


    <template class="import-project">
      <div class="text-center">
        <v-dialog
          v-model="dialog_import_project"
          max-width="520"
          scrollable
          content-class="page-dialog"
          :key="dialog_import_project_key"
          :persistent="import_project_loading"
          @click:outside="onImportDialogOutsideClick"
        >
          <v-card class="page-card">
            <div class="page-dialog-head">
              <div class="page-dialog-title">
              <span v-if="import_dialog_step === 'conflict'">{{$t("import_project_idno_conflict_title")}}</span>
              <span v-else>{{$t("import_project")}}</span>
              </div>
              <v-btn icon small @click="closeImportDialog" :disabled="import_project_loading" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
            </div>

            <div class="page-dialog-body">
              <div v-if="import_dialog_step === 'conflict'" class="pt-2">
                <p>
                  {{$t("import_project_idno_conflict_message_prefix")}}
                  <a v-if="import_conflict_existing_sid"
                    :href="importConflictProjectUrl"
                    target="_blank"
                    rel="noopener noreferrer">{{import_conflict_package_idno}}</a><span v-else>{{import_conflict_package_idno}}</span>{{$t("import_project_idno_conflict_message_suffix")}}
                </p>
                <p class="mb-0">{{$t("import_project_idno_conflict_study_idno_note", {idno: import_conflict_package_idno})}}</p>
              </div>

              <template v-else>
                <div class="mb-2">
                  <div class="page-dialog-label">{{$t("select_project_type")}}</div>
                  <v-select
                      :items="ProjectTypes"
                      label=""
                      item-text="text"
                      item-value="value"
                      label=""
                      persistent-hint
                      return-object
                      dense
                      outlined
                      v-model="import_project_type"
                      :disabled="import_project_loading"
                  ></v-select>
                </div>
                <div class="mb-2">
                  <div class="page-dialog-label">
                  {{$t("upload_file")}}
                    <?php /*
                    <span><button type="button" class="btn btn-sm btn-link" @click="upload_type='file'">Upload file</button></span>
                    <span><button type="button" class="btn btn-sm btn-link" @click="upload_type='url'">URL</button></span>
                    */ ?>
                  </div>
                  <v-file-input v-if="upload_type=='file'"
                    accept=".json,.jsonl,.xml,.zip"
                    label=""
                    truncate-length="50"
                    dense
                    outlined
                    v-model="import_file"
                    prepend-icon=""
                    prepend-inner-icon="mdi-file-upload"
                    :disabled="import_project_loading"
                  ></v-file-input>

                  <v-text-field v-if="upload_type=='url'"
                    label=""
                    dense
                    outlined
                    v-model="import_url"
                    prepend-icon=""
                    prepend-inner-icon="mdi-link"
                    :disabled="import_project_loading">
                  </v-text-field>
                </div>
              </template>

              <div v-if="import_project_loading" class="mb-2 mt-3">
                <v-progress-linear
                  :indeterminate="!import_upload_show_progress"
                  :value="import_upload_show_progress ? import_upload_percent : 0"
                  color="primary"
                ></v-progress-linear>
                <div class="caption mt-1" v-if="import_status_message">{{import_status_message}}</div>
              </div>

              <div v-if="import_file_errors">
                <div class="page-dialog-note is-error">
                  <strong>{{$t("failed")}}</strong>
                  <div>{{formatImportError(import_file_errors)}}</div>
                </div>
              </div>
            </div>

            <div class="page-dialog-actions">
              <template v-if="import_dialog_step === 'conflict'">
                <v-btn class="page-btn" small outlined @click="cancelImportConflict" :disabled="import_project_loading">
                  {{$t("cancel")}}
                </v-btn>
                <v-btn class="page-btn page-btn-primary" small depressed color="primary" @click="importProjectAnyway" :loading="import_project_loading" :disabled="import_project_loading">
                  {{$t("import")}}
                </v-btn>
              </template>
              <template v-else>
                <v-btn class="page-btn" small outlined @click="closeImportDialog" :disabled="import_project_loading">
                  {{$t("cancel")}}
                </v-btn>
                <v-btn class="page-btn page-btn-primary" small depressed color="primary" @click="importProject" :loading="import_project_loading" :disabled="!this.import_file || this.import_project_loading">
                  {{$t("import")}}
                </v-btn>
              </template>
            </div>
          </v-card>
        </v-dialog>
      </div>
    </template>


    <template>
      <v-menu
        v-model="show_project_menu"
        :position-x="menu_x"
        :position-y="menu_y"
        absolute
        left
      >

        <v-list dense class="datafiles-menu">
          <v-list-item @click="ShareProject(menu_active_project_id)">
            <v-list-item-icon><v-icon small>mdi-share-variant-outline</v-icon></v-list-item-icon>
            <v-list-item-title>{{$t('share')}}</v-list-item-title>
          </v-list-item>
          <v-list-item @click="viewAccessPermissions(menu_active_project_id)">
            <v-list-item-icon><v-icon small>mdi-account-key-outline</v-icon></v-list-item-icon>
            <v-list-item-title>{{$t('view_access')}}</v-list-item-title>
          </v-list-item>
          <v-list-item @click="transferOwnership(menu_active_project_id)">
            <v-list-item-icon><v-icon small>mdi-account-switch-outline</v-icon></v-list-item-icon>
            <v-list-item-title>{{$t('transfer_ownership')}}</v-list-item-title>
          </v-list-item>
          <v-divider class="my-1"></v-divider>
          <v-list-item @click="addProjectToCollection(menu_active_project_id)">
            <v-list-item-icon><v-icon small>mdi-folder-plus-outline</v-icon></v-list-item-icon>
            <v-list-item-title>{{$t('add_to_collection')}}</v-list-item-title>
          </v-list-item>
          <v-list-item @click="manageProjectTags(menu_active_project_id)">
            <v-list-item-icon><v-icon small>mdi-tag-outline</v-icon></v-list-item-icon>
            <v-list-item-title>{{$t('tags')}}</v-list-item-title>
          </v-list-item>
          <v-divider class="my-1"></v-divider>
          <v-list-item @click="createProjectRevision(menu_active_project_id)">
            <v-list-item-icon><v-icon small>mdi-source-branch</v-icon></v-list-item-icon>
            <v-list-item-title>{{$t('create_version')}}</v-list-item-title>
          </v-list-item>
          <v-list-item @click="duplicateProject(menu_active_project_id)">
            <v-list-item-icon><v-icon small>mdi-content-copy</v-icon></v-list-item-icon>
            <v-list-item-title>{{$t('duplicate_project')}}</v-list-item-title>
          </v-list-item>
          <v-divider class="my-1"></v-divider>
          <v-list-item @click="ExportProjectJSON(menu_active_project_id)">
            <v-list-item-icon><v-icon small>mdi-code-json</v-icon></v-list-item-icon>
            <v-list-item-title>{{$t('export_json')}}</v-list-item-title>
          </v-list-item>
          <v-list-item @click="ExportProjectPackage(menu_active_project_id)">
            <v-list-item-icon><v-icon small>mdi-folder-zip-outline</v-icon></v-list-item-icon>
            <v-list-item-title>{{$t('export_package_zip')}}</v-list-item-title>
          </v-list-item>
          <v-divider class="my-1"></v-divider>
          <v-list-item class="datafiles-menu-danger" @click="DeleteProject(menu_active_project_id)">
            <v-list-item-icon><v-icon small>mdi-delete-outline</v-icon></v-list-item-icon>
            <v-list-item-title>{{$t('delete')}}</v-list-item-title>
          </v-list-item>
        </v-list>
      </v-menu>
    </template>


    </v-app>
  </div>

  <script src="<?php echo base_url();?>vue-app/assets/vue.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vue-router.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vuex.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/axios.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vuetify.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/session_channel.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/global-session-handler.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/global-login-plugin.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/lodash.min.js"></script>
  <!--
  <script src="https://cdn.jsdelivr.net/npm/vue-deepset@0.6.3/vue-deepset.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/deepdash/browser/deepdash.standalone.min.js"></script>
  -->

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.13.0/css/all.min.css" crossorigin="anonymous" />

  <style>
    .control-border-top .v-input__control {
      border-top: 1px solid #e0e0e0;
    }
  </style>

  <script>

    <?php
    echo $this->load->view("vue/vue-global-eventbus.js", null, true);
    echo $this->load->view("vue/vue-alert-dialog-component.js", null, true);
    echo $this->load->view("vue/vue-confirm-dialog-component.js", null, true);
    echo $this->load->view("metadata_editor/vue-page-confirm-component.js", null, true);
    echo $this->load->view("metadata_editor/vue-toast-component.js", null, true);
    echo $this->load->view("project/user-initials.js", null, true);
    echo $this->load->view("project/vue-project-share-component.js", null, true);
    echo $this->load->view("project/vue-collection-remove-component.js", null, true);
    echo $this->load->view("project/vue-project-tags-manage-dialog-component.js", null, true);
    echo $this->load->view("project/collection-tree-search.js", null, true);
    echo $this->load->view("project/vue-collection-share-component.js", null, true);
    echo $this->load->view("project/vue-project-access-component.js", null, true);
    echo $this->load->view("project/vue-transfer-ownership-component.js", null, true);
    echo $this->load->view("editor_common/global-sidebar-component.js", null, true);
    echo $this->load->view("metadata_editor/vue-login-component.js", null, true);
    echo $this->load->view("editor_common/global-site-header-component.js", null, true);
    echo $this->load->view("project/vue-create-revision-component.js", null, true);
    echo $this->load->view("project/vue-duplicate-project-component.js", null, true);
    echo $this->load->view("project/vue-list-revisions-component.js", null, true);
    echo $this->load->view("metadata_editor/vue-resumable-chunk-uploader.js", null, true);
    echo $this->load->view("project/vue-user-filter-component.js", null, true);
    echo $this->load->view("project/vue-tag-filter-component.js", null, true);

    ?>

    const translation_messages = {
      default: <?php echo json_encode($translations,JSON_HEX_APOS);?>
    }

    const i18n = new VueI18n({
      locale: 'default', // set locale
      messages: translation_messages, // set locale messages
    })

    // 1. Define route components.        
    const Home = {
      template: '<div>Home -todo </div>'
    }
    const ShareProject = {
      props: ['value'],
      template: '<div><vue-project-share /> </div>'
    }


    //routes
    const routes = [{
        path: '<?php echo site_url("editor");?>',
        component: Home,
        name: 'home'
      },
      {
        path: '/share',
        component: ShareProject,
        name: 'share'
      }
    ]

    const router = new VueRouter({
      routes, 
      mode: 'history'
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
    });


    const momentMixin = {
      methods: {
          // the API sends dates with their time zone; they are shown in the user's own
          momentDate(date) {
            return moment(date).format("YYYY-MM-DD");
          },
          momentDateLong(date) {
            return moment(date).format("YYYY-MM-DD HH:mm:ss");
          },
          // "12 min ago", "2 h ago", "Yesterday", "Nov 21" or "Nov 21, 2025"
          momentShortDate(date) {
            const value = moment(date);
            const now = moment();
            const minutes = now.diff(value, 'minutes');

            if (minutes < 1) {
              return this.$t('time_just_now');
            }
            if (minutes < 60) {
              return this.$t('time_minutes_ago', {count: minutes});
            }
            if (value.isSame(now, 'day')) {
              return this.$t('time_hours_ago', {count: now.diff(value, 'hours')});
            }
            if (value.isSame(now.clone().subtract(1, 'day'), 'day')) {
              return this.$t('time_yesterday');
            }
            return value.format(value.isSame(now, 'year') ? 'MMM D' : 'MMM D, YYYY');
          },
          momentDateTime(date) {
            return moment(date).format("MMM D, YYYY, h:mm A");
          },
          momentAgo(date) {
            let utc_date = moment(date, "YYYY-MM-DD HH:mm:ss").toDate();
            return moment.utc(date).fromNow();
          }
        }
      }

    Vue.mixin(momentMixin);

    // Use GlobalLoginPlugin for session handling
    if (typeof GlobalLoginPlugin !== 'undefined') {
        Vue.use(GlobalLoginPlugin);
    }

    vue_app = new Vue({
      el: '#app',
      i18n,
      vuetify: vuetify,
      router: router,
      data: {
        page_layout: 'list',
        projects: [],
        project_size_info:[],
        selected_projects: [],
        is_loading: false,
        loading_status: null,
        form_errors: [],
        facets: [],
        facet_menu: null, // key of the open filter menu
        collection_search: '',
        collection_tree_search: '', // collection_search, applied after a short pause in typing
        collection_tree_open: [],
        exclude_collections_filter: false,
        dialog_user_filter: false,
        dialog_tag_filter: false,
        updating_route: false,
        pagination_page: 0,
        dialog_create_project: false,
        dialog_import_project: false,
        dialog_import_project_key: 0,
        import_file: null,
        import_url:null,
        import_project_type: null,
        upload_type:'file',
        import_project_loading: false,
        import_file_errors:null,
        import_upload_id: null,
        import_upload_percent: 0,
        import_upload_show_progress: false,
        import_status_message: '',
        import_dialog_step: 'form',
        import_conflict_package_idno: '',
        import_conflict_existing_sid: null,
        dialog_share_project: false,
        dialog_share_options: [],
        dialog_access_project:false,
        dialog_access_options:[],
        dialog_share_collection: false,
        dialog_share_collection_options: [],
        dialog_transfer_ownership: false,
        dialog_transfer_ownership_options: [],
        dialog_manage_collections: false,
        dialog_manage_collections_options: {},
        dialog_manage_tags: false,
        dialog_manage_tags_options: {},
        users_list: null,
        errors:[],
        projects_shared: [],
        search_keywords: '',
        search_filters: {},
        collapsible_list: [], //show/hide project details
        search_debounce_timer: null,
        is_searching: false,
        show_project_menu: false,        
        menu_x: 0,
        menu_y: 0,
        menu_active_project_id: null,
        schemas: [],
        schema_map: {},
        data_types: {},        
        sort_by_options:[],            
        sort_by:"updated_desc",
        collections_flat_list:[],
        dialog_project_revision: false,
        dialog_project_revision_options: {},
        dialog_project_revision_key: 0,
        dialog_duplicate_project: false,
        dialog_duplicate_project_options: {},
        dialog_duplicate_project_key: 0,
      },
      created: async function() {
        //reload projects on window focus
        document.addEventListener("visibilitychange", function() {
              if (!document.hidden){
                vue_app.onWindowFocus();
              }               
        });
      },

      mounted: function() {        
        this.is_loading = true;
        this.loadProjects();
        this.loadFacets();
        this.initSchemas();
        this.initSortOptions();
        //this.ReadFilterQS();        
      },
      computed: {
        // how many projects on this page are ticked: 'all', 'some' or 'none'
        pageSelection: function() {
          const projects = this.Projects || [];
          const count = projects.filter(project => this.selected_projects.indexOf(project.id) !== -1).length;
          return count === 0 ? 'none' : (count === projects.length ? 'all' : 'some');
        },
        Title() {
          return 'title';
        },
        DataTypes() {
          let sorted = {};
          let sorted_keys = Object.keys(this.data_types).sort();
          for (k in sorted_keys) {
            sorted[sorted_keys[k]] = this.data_types[sorted_keys[k]];
          }
          return sorted;
        },
        ProjectTypes() {
          let types = [];
          for (k in this.data_types) {
            let translatedText = this.data_types[k];
            if (k && this.$te && this.$te(k)) {
              const translated = this.$t(k);
              if (translated && translated !== k) {
                translatedText = translated;
              }
            }
            types.push(
              {
                value: k,
                text: translatedText                
              }
            );
          }
          return types;
        },
        importConflictProjectUrl() {
          if (!this.import_conflict_existing_sid) {
            return '#';
          }
          return siteApiUrl('editor/edit/' + this.import_conflict_existing_sid);
        },
        
        Projects() {
          return this.projects.projects;
        },
        ProjectsCount() {
          if (this.projects && this.projects.total) {
            return this.projects.total;
          }
          return 0;
        },
        PaginationTotalPages() {
          return Math.ceil(this.projects.total / this.projects.limit);
        },
        PaginationOffset() {
          let pageSize = this.projects.limit;
          let currentPage = this.pagination_page - 1;
          let result= pageSize * currentPage;
          if (!result){
            return 0;
          }
          return result;
        },
        PaginationCurrentPage() {
          let offset = this.projects.offset;
          let limit = this.projects.limit;
          return Math.ceil(offset / limit) + 1;
        },
        SearchFiltersQuerystring() {
          return jQuery.param(this.search_filters);
        },
        // the toolbar filters: ownership has its own tabs
        filterFacets() {
          return _.omit(this.facets, 'ownership');
        },
        ownershipTabs() {
          return [
            {value: '', text: this.$t('all_projects')},
            {value: 'self', text: this.$t('my_projects')},
            {value: 'shared', text: this.$t('shared_with_me')}
          ];
        },
        ownership() {
          return (this.search_filters.ownership || [])[0] || '';
        },
        // collection id => "Regions / Africa East / Health", from the tree of the collection filter
        collectionPaths() {
          const paths = {};
          const visit = function(items, parent) {
            (items || []).forEach(item => {
              paths[item.id] = parent + item.title;
              visit(item.items, paths[item.id] + ' / ');
            });
          };
          visit(this.facets.collection, '');
          return paths;
        },
        // one item per selected filter value, for the chips under the toolbar
        activeFilters() {
          const active = [];
          Object.keys(this.filterFacets).forEach(key => {
            const label = key === 'collection' && this.exclude_collections_filter ? this.$t('collections_excluded') : this.$t(key);
            this.facetSelected(key).forEach((id, index) => {
              const name = this.getFacetTitleById(key, id);
              const path = key === 'collection' ? this.collectionPath({id: id, title: name}) : name;
              active.push({key: key, id: id, index: index, text: label + ': ' + name, title: label + ': ' + path});
            });
          });
          return active;
        },
        sortLabel() {
          const option = this.sort_by_options.find(x => x.value === this.sort_by);
          return option ? option.text.trim() : '';
        }
      },

      watch: {
        SearchFiltersQuerystring: function(new_, old_) {
            this.search();
        },
        collection_search: function() {
          this.applyCollectionSearch();
        },
        sort_by: function(new_, old_) {
            this.search();
        },
        exclude_collections_filter: function(newVal, oldVal) {
            this.search();
        },
        $route: {
          handler: function(newRouteValue, oldRouteValue){
            // Only read filters if route actually changed (not programmatic update)
            if (!oldRouteValue || newRouteValue.fullPath !== oldRouteValue.fullPath) {
              // Don't reload if we just updated the route ourselves
              if (!this.updating_route) {
                this.ReadFilterQS();
              }
            }
          },
          deep: true
        }
      },
      methods: {
        // "v1.2.0 · 3 versions"; the list comes newest first
        versionsLabel: function(versions) {
          const count = versions.length === 1 ? this.$t('versions_count_one') : this.$t('versions_count', { count: versions.length });
          return 'v' + versions[0].version_number + ' · ' + count;
        },
        toggleRevisions: function(project_id) {
          let project = this.Projects.find(x => x.id == project_id);
          if (project) {
            Vue.set(project, 'versions_show', !project.versions_show);
          }
        },
        createProjectRevision: function(project_id) {

          let project = this.Projects.find(x => x.id == project_id);

          this.dialog_project_revision_options = {
            'project_id': project_id,
            'project': project || []
          };
          this.dialog_project_revision_key++;
          this.dialog_project_revision = true;
        },
        duplicateProject: function(project_id) {
          this.show_project_menu = false;
          let project = this.Projects.find(x => x.id == project_id);
          this.dialog_duplicate_project_options = {
            'project_id': project_id,
            'project': project || {}
          };
          this.dialog_duplicate_project_key++;
          this.dialog_duplicate_project = true;
        },


        pageLink: function(page) {
          window.location.href = CI.site_url + '/' + page;
        },
        compareSelectedProjects: async function() {
          if (this.selected_projects.length === 2) {
            // Find the selected projects in the existing Projects array
            const project1 = this.Projects.find(p => p.id == this.selected_projects[0]);
            const project2 = this.Projects.find(p => p.id == this.selected_projects[1]);
            
            if (!project1 || !project2) {
              await this.$alert(this.$t('projects_not_found'), { color: 'error' });
              return;
            }
            
            if (project1.type !== project2.type) {
              await this.$alert(this.$t('cannot_compare_different_types'), { color: 'warning' });
              return;
            }
            
            // If types match, proceed with comparison
            window.open(CI.site_url + '/editor/compare?project1=' + this.selected_projects[0] + '&project2=' + this.selected_projects[1], '_blank');
          }
        },
        showProjectMenu (e, projectId) {
          e.preventDefault()
          this.show_project_menu = false
          const button = e.currentTarget.getBoundingClientRect()
          this.menu_x = button.right
          this.menu_y = button.bottom
          this.menu_active_project_id = projectId          
          this.$nextTick(() => {
            this.show_project_menu = true
          })
        },
        onProjectPanelClick: function (projectIndex)
        {
          if (!this.Projects[projectIndex].size){
            this.getProjectSize(this.Projects[projectIndex].id, projectIndex);
          }
        },

        checkboxOnClick: function(e) {
          e.cancelBubble = true;
        },
        initSchemas: function(){
          const url = CI.site_url.replace(/\/?$/, '/') + 'api/schemas';
          axios.get(url)
            .then((response)=>{
              let list = (response.data && Array.isArray(response.data.schemas)) ? response.data.schemas : [];
              const allowed = CI.user_info && CI.user_info.enabled_project_schemas;
              if (Array.isArray(allowed) && allowed.length > 0) {
                const allowedSet = {};
                allowed.forEach(function(uid) { allowedSet[uid] = true; });
                list = list.filter(function(s) {
                  return s && s.uid && allowedSet[s.uid];
                });
              }
              this.schemas = list;
              const mapped = {};
              const types = {};
              list.forEach(s=>{
                const uid = s.uid;
                const label = s.display_name || s.title || uid;
                const icon = s.icon_full_url || s.icon_url || null;
                const alias = (s.alias && typeof s.alias === 'string' && s.alias.length) ? s.alias : null;
                const matchKeys = alias ? [uid, alias] : [uid];
                mapped[uid] = { label: label, icon: icon, aliases: alias ? [alias] : [], matchKeys: matchKeys };
                types[uid] = label;
              });
              this.schema_map = mapped;
              this.data_types = types;
            })
            .catch((error)=>{
              console.error('Failed to load schemas', error);
              this.schema_map = {};
              this.data_types = {};
            });
        },
        canonicalSchemaForType: function(type){
          if (!type){ return null; }
          if (this.schema_map[type]){ return type; }
          for (const uid in this.schema_map){
            const entry = this.schema_map[uid];
            if (entry.matchKeys && entry.matchKeys.indexOf(type) !== -1){
              return uid;
            }
          }
          return type;
        },
        initSortOptions: function(){
          this.sort_by_options=[
            {value:"title_asc",text:this.$t("title_az")},
            {value:"title_desc",text:this.$t("title_za")},
            {value:"updated_asc",text:this.$t("oldest")},
            {value:"updated_desc",text:this.$t("recent")}
          ];
        },
        onFilterClick: function(facet_key, facet) {
        },
        CreateFilterQS: function(){
          let search_filters = {};
          for(i=0;i<Object.keys(this.search_filters).length;i++){
            let filter_name=Object.keys(this.search_filters)[i];
            let qsKey = filter_name === 'tags' ? 'tag' : filter_name;
            search_filters[qsKey]=this.search_filters[filter_name].join(",");
          }

          //sort
          search_filters.sort_by=this.sort_by;

          //keyword search
          search_filters.keywords=this.search_keywords;

          //exclude collections filter
          if(this.exclude_collections_filter){
            search_filters.exclude_collections='true';
          }

          //users filter (now using users_filter facet)
          if(this.search_filters.users_filter && this.search_filters.users_filter.length > 0){
            search_filters.users=this.search_filters.users_filter.join(",");
          }

          this.updating_route = true;
          this.$router.replace({ path: '', query: search_filters}).catch(() => {});
          this.$nextTick(() => {
            this.updating_route = false;
          });
        },
        ReadFilterQS: function()
        {
          let urlParams = new URLSearchParams(window.location.search);

          //get from querystring
          let search_filters = {};
          for(i=0;i<Object.keys(this.search_filters).length;i++){
            let filter_name=Object.keys(this.search_filters)[i];
            let paramName = filter_name === 'tags' ? 'tag' : filter_name;
            let values=urlParams.get(paramName);
            
            if (values && values.length>0){
              search_filters[filter_name]=values.split(",");
            }
          }

          // older links can have both: that is the "All projects" tab
          if (search_filters.ownership && search_filters.ownership.length > 1) {
            search_filters.ownership = [];
          }

          //apply filters
          for(f=0;f<Object.keys(search_filters).length;f++){
            let filter_name=Object.keys(search_filters)[f];
            this.search_filters[filter_name]=search_filters[filter_name];
          }

          //keyword search
          this.search_keywords=urlParams.get('keywords');

          //exclude collections filter
          let exclude_param = urlParams.get('exclude_collections');
          this.exclude_collections_filter = (exclude_param === 'true');


          //set sort
          let sort_=urlParams.get('sort_by');
          if (!sort_==''){
            if (this.sort_by_options.find(x => x.value == sort_)){
              this.sort_by=sort_;
            }
          }
        },
        onWindowFocus: function() {
          this.search();
        },
        projectEditUrl: function(project_id) {
          return CI.site_url + '/editor/edit/' + project_id;
        },        
        search: function() {
          this.pagination_page = 1;
          this.CreateFilterQS();
          this.loadProjects();
        },
        clearSearch: function() {
          clearTimeout(this.search_debounce_timer);
          this.search_keywords = '';
          this.search();
        },
        onSearchInput: function() {
          // Show immediate feedback that search is being prepared
          this.is_searching = true;
          
          // Clear existing timer
          if (this.search_debounce_timer) {
            clearTimeout(this.search_debounce_timer);
          }
          
          // Set new timer for debounced search
          var self = this;
          this.search_debounce_timer = setTimeout(function() {
            self.search();
          }, 500); // 500ms delay
        },
        getFacetTitleById: function(facet_name, facet_id) {
          if (!this.facets[facet_name]) {
            return '';
          }

          //find facet by id
          let facet = this.facets[facet_name].find(x => x.id == facet_id);

          if (facet_name == 'collection') {
            facet=this.searchNestedCollectionsFacet(facet_id);
          }

          if (facet) {
            return this.facetLabel(facet_name, facet);
          }

          return facet_id;
        },
        searchNestedCollectionsFacet: function(facet_id) {

          let searchCollections=function(collections){
            
            for (let i = 0; i < collections.length; i++) {
              let collection = collections[i];

              if (collection.id == facet_id) {
                return collection;
              }

              if (collection.items){
                let found=searchCollections(collection.items);
                if (found){
                  return found;
                }
              }
            }
                
          }

          let facet=searchCollections(this.facets.collection);
          return facet;         
        },
        loadFacets: function() {
          vm = this;
          
          // Build URL with current query parameters to get filter_users
          let urlParams = new URLSearchParams(window.location.search);
          let url = CI.site_url + '/api/editor/facets?' + urlParams.toString();
          
          return axios
            .get(url)
            .then(function(response) {
              vm.facets = response.data.facets;
              let facet_types = Object.keys(vm.facets);

              for (i = 0; i < facet_types.length; i++) {
                let facet_name = facet_types[i];
                Vue.set(vm.search_filters, facet_name, []);
              }
              
              vm.ReadFilterQS();
            })
            .catch(function(error) {
              console.log("error", error);
            });
        },        
        getProjectSize: function(projectId,projectIndex) {
          vm = this;
          let url = CI.site_url + '/api/files/size/' + projectId;
          return axios
            .get(url)
            .then(function(response) {
              Vue.set(vm.projects.projects[projectIndex], 'size', response.data.result);
              
            })
            .catch(function(error) {
              console.log("error", error);
            });
        },
        loadProjects: function() {
          vm = this;

          let urlParams = new URLSearchParams(window.location.search);          
          let keywords= urlParams.get('keywords');
          urlParams.delete('keywords');
          
          let url = CI.site_url + '/api/editor/?offset=' + this.PaginationOffset +
            '&' + urlParams.toString();

          if (keywords && keywords.length>0){
            url += '&keywords=' + encodeURIComponent(keywords);
          }

          // Ensure exclude_collections parameter is passed
          if (this.exclude_collections_filter) {
            if (url.indexOf('exclude_collections') === -1) {
              url += '&exclude_collections=true';
            }
          }

          console.log('Loading projects with URL:', url);

          // Track search/filter event
          let searchData = null;
          if (typeof Analytics !== 'undefined') {
            const searchParams = new URLSearchParams(window.location.search);
            const collectedParams = {};
            
            // Only include non-empty parameters
            if (searchParams.get('type')) collectedParams.types = searchParams.get('type');
            if (searchParams.get('keywords')) collectedParams.keywords = searchParams.get('keywords');
            if (searchParams.get('collection')) collectedParams.collection = searchParams.get('collection');
            if (searchParams.get('ownership')) collectedParams.ownership = searchParams.get('ownership');
            if (searchParams.get('sort_by')) collectedParams.sort_by = searchParams.get('sort_by');
            
            // Track if there are any filters/search
            if (Object.keys(collectedParams).length > 0) {
              searchData = collectedParams;
              Analytics.trackSearch(searchData);
            }
          }

          this.loading_status = this.$t('loading_projects');
          this.is_searching = true;
          this.errors = [];

          return axios
            .get(url)
            .then(function(response) {
              
              if (!response.data.projects){
                vm.errors.push(response.data);
                throw new Error(response.data);
              }

              // the last project on this page is gone: show the page before it
              if (!response.data.projects.length && response.data.total > 0 && vm.pagination_page > 1) {
                vm.pagination_page = Math.min(vm.pagination_page - 1, Math.ceil(response.data.total / response.data.limit));
                return vm.loadProjects();
              }

              // keep the version lists that are open
              const open_versions = ((vm.projects && vm.projects.projects) || []).filter(x => x.versions_show).map(x => x.id);
              response.data.projects.forEach(function(project) {
                project.versions_show = open_versions.indexOf(project.id) !== -1;
              });

              vm.projects = response.data;
              vm.pagination_page = vm.PaginationCurrentPage;
              
              // Track search results count
              if (typeof Analytics !== 'undefined' && searchData) {
                Analytics.trackEvent('search_results', {
                  results_count: response.data.found || 0
                });
              }
            })
            .catch(function(error) {
              console.log("error", error);
            })
            .then(function() {
              vm.loading_status = "";
              vm.is_searching = false;
              vm.is_loading = false;
            });
        },
        createProject: async function(type) {
          vm = this;
          let form_data = {};
          let url = CI.site_url + '/api/editor/create/' + type;
          this.loading_status = this.$t("processing_please_wait");
          this.dialog_create_project = false;

          try {
            let response = await axios.post(url, form_data);
            if (response.data.id) {
              vm.EditProject(response.data.id);
            }
            vm.loadProjects();
          } catch (error) {
            console.log("error", error);
            await vm.$alert(vm.$extractErrorMessage(error), { 
              title: "Failed to create project",
              color: 'error' 
            });
          }
        },
        EditProject: function(id, options)
        {
          let hash = (options && options.hash) ? options.hash : '';
          if (hash && hash.charAt(0) !== '#') {
            hash = '#' + hash;
          }
          let window_ = window.open(CI.site_url + '/editor/edit/' + id + hash, 'project-' + id);
          if (window_){
            window_.focus();
          }
        },
        viewAccessPermissions: async function (id)
        {
          let ProjectAccessPermissions= await this.getProjectAccessPermissions(id);
          this.dialog_access_options = {
              'project_access':ProjectAccessPermissions,
            };
            this.dialog_access_project = true;
        },
        transferOwnership: function(id) {
          this.dialog_transfer_ownership_options = {
            'projects': [id]
          };
          this.dialog_transfer_ownership = true;
        },
        transferSelectedProjects: async function() {
          if (this.selected_projects.length == 0) {
            await this.$alert(this.$t("select_atleast_one_project"), { color: 'warning' });
            return false;
          }
          this.dialog_transfer_ownership_options = {
            'projects': this.selected_projects.slice()
          };
          this.dialog_transfer_ownership = true;
        },
        onOwnershipTransferred: function() {
          this.selected_projects = [];
          this.search();
        },
        ExportProjectPackage: function(id) {
          let url = CI.site_url + '/api/packager/download_zip/' + id + '/1';
          window.open(url, '_blank');
        },
        ExportProjectJSON: function(id) {
          let url = CI.site_url + '/api/editor/json/' + id;
          window.open(url, '_blank');
        },
        ShareProject: async function(id) { 
          try {
            let vm = this;
            let hasPermissionsToShare = await this.hasProjectAdminAccess(id);

            if (!hasPermissionsToShare){
              await this.$alert(this.$t("no_permissions_to_share"), { color: 'error'});              
              return false;
            }

            let users = await this.getUsersList();
            let SharedUsers = await this.getProjectSharedUsers(id);

            this.dialog_share_options = {
              'users': users,
              'shared_users': SharedUsers,
              'key': id,
              'project_id': id
            };
            this.dialog_share_project = true;
            this.loadProjects();

          } catch (e) {
            console.log("shareProject error", e);
            let message = vm.$extractErrorMessage(e);
            await vm.$alert(message, { color: 'error'});
          }
        },
        DeleteProject: async function(id) {
          let project = this.Projects.find(x => x.id == id);
          let confirmed = await PageConfirm.ask({
            title: this.$t('delete_project'),
            message: this.$t('confirm_delete_project', { title: (project && project.title) || this.$t('untitled') }),
            confirmLabel: this.$t('delete'),
            danger: true
          });
          if (!confirmed) {
            return false;
          }

          vm = this;
          let url = CI.site_url + '/api/editor/delete/' + id;

          try {
            await axios.post(url);
            vm.loadProjects();
          } catch (error) {
            console.log("error", error);
            await vm.$alert(vm.$extractErrorMessage(error), { 
              title: "Failed to delete",
              color: 'error' 
            });
          }
        },
        DeleteProjectRevision: async function(revision) {
          let confirmed = await PageConfirm.ask({
            title: this.$t('delete_version'),
            message: this.$t('confirm_delete_version', { version: 'v' + revision.version_number }),
            confirmLabel: this.$t('delete'),
            danger: true
          });
          if (!confirmed) {
            return false;
          }

          vm = this;
          let url = CI.site_url + '/api/versions/delete_by_id';
          let options = {
            id: revision.id
          };

          try {
            await axios.post(url, options);
            vm.loadProjects();
          } catch (error) {
            console.log("error", error);
            await vm.$alert(vm.$extractErrorMessage(error), { 
              title: "Failed to delete",
              color: 'error' 
            });
          }
        },
        getProjectIcon: function(type) {
          // Use schema icon URL if available, fallback to MDI icon name
          const canonical = this.canonicalSchemaForType(type);
          if (canonical && this.schema_map[canonical] && this.schema_map[canonical].icon) {
            // Return the icon URL from schema
            return this.schema_map[canonical].icon;
          }
          // Fallback to MDI icon name if schema icon not available
          const map = {
            'document':'mdi-file-document','microdata':'mdi-database','survey':'mdi-database',
            'geospatial':'mdi-earth','table':'mdi-table','indicator':'mdi-chart-line','timeseries':'mdi-chart-line',
            'indicator-db':'mdi-resistor-nodes','timeseries-db':'mdi-resistor-nodes','image':'mdi-file-image',
            'video':'mdi-video','script':'mdi-file-code'
          };
          return map[canonical] || 'mdi-file-tree';
        },
        schemaIcon: function(type){
          const canonical = this.canonicalSchemaForType(type);
          if (canonical && this.schema_map[canonical] && this.schema_map[canonical].icon){
            return this.schema_map[canonical].icon;
          }
          return null;
        },
        getSchemaLabel: function(schema){
          if (!schema){
            return this.$te && this.$te('unknown') ? this.$t('unknown') : 'Unknown';
          }
          // Try to translate using the schema UID (like facets do)
          if (schema.uid && this.$te && this.$te(schema.uid)){
            const translated = this.$t(schema.uid);
            if (translated && translated !== schema.uid){
              return translated;
            }
          }
          // Fallback to the label (display_name || title || uid)
          return schema.display_name || schema.title || schema.uid || (this.$te && this.$te('unknown') ? this.$t('unknown') : 'Unknown');
        },
        PaginatePage: function(page) {
          window.scrollTo(0, 0);
          this.loadProjects();
        },
        removeFilter: function(filter_type, value_idx) {
         this.$delete(this.search_filters[filter_type], value_idx);
        },
        clearFacet: function(facet_key) {
          this.search_filters[facet_key] = [];
          if (facet_key === 'collection') {
            this.exclude_collections_filter = false;
          }
        },
        clearFilters: function() {
          Object.keys(this.filterFacets).forEach(key => this.clearFacet(key));
        },
        showOwnership: function(value) {
          this.clearSelection();
          Vue.set(this.search_filters, 'ownership', value ? [value] : []);
        },
        facetSelected: function(facet_key) {
          return this.search_filters[facet_key] || [];
        },
        facetLabel: function(facet_key, facet) {
          if (facet_key === 'type') {
            return this.typeLabel(facet.id);
          }
          return facet.title;
        },
        applyCollectionSearch: _.debounce(function() {
          this.collection_tree_search = (this.collection_search || '').trim();
          this.collection_tree_open = collectionBranchesWithMatches(this.facets.collection, this.collection_tree_search);
        }, 250),
        typeLabel: function(type) {
          if (this.$te(type)) {
            return this.$t(type);
          }
          return this.data_types[this.canonicalSchemaForType(type)] || type;
        },
        // "Shared with amina khalil (Editor), john (Viewer) +2 more"
        collaboratorsTitle: function(project) {
          const labels = {view: 'role_viewer', edit: 'role_editor', admin: 'role_admin'};
          const people = project.collaborators;
          const names = people.users.map(user => user.display_name + (labels[user.permissions] ? ' (' + this.$t(labels[user.permissions]) + ')' : ''));
          const more = people.total - people.users.length;
          return this.$t('shared_with_people', {names: names.join(', ')}) + (more > 0 ? ' +' + more + ' ' + this.$t('more') : '');
        },
        userInitials: userInitials,
        // the name only, for a collection that is not in the user's tree
        collectionPath: function(collection) {
          return this.collectionPaths[collection.id] || collection.title;
        },
        hasChips: function(project) {
          return ['versions', 'collections', 'tags'].some(key => project[key] && project[key].length > 0);
        },
        clearSelection: function() {
          this.selected_projects = [];
        },
        onApplyUserFilter: function(selected_users) {
            if (!this.facets.users_filter) {
                Vue.set(this.facets, 'users_filter', []);
            }
            
            if (!this.search_filters.users_filter) {
                Vue.set(this.search_filters, 'users_filter', []);
            }
            
            selected_users.forEach(user => {
                if (!this.facets.users_filter.find(u => u.id === user.id)) {
                    this.facets.users_filter.push({
                        id: user.id,
                        title: userLabel(user)
                    });
                }
                
                if (!this.search_filters.users_filter.includes(user.id)) {
                    this.search_filters.users_filter.push(user.id);
                }
            });
        },
        openUserFilterDialog: function() {
            this.facet_menu = null;
            this.dialog_user_filter = true;
        },
        onApplyTagFilter: function(selected_tags) {
            if (!this.facets.tags) {
                Vue.set(this.facets, 'tags', []);
            }
            if (!this.search_filters.tags) {
                Vue.set(this.search_filters, 'tags', []);
            }
            selected_tags.forEach(tag => {
                if (!this.facets.tags.find(t => t.id === tag.id)) {
                    this.facets.tags.push({
                        id: tag.id,
                        title: tag.tag
                    });
                }
                if (!this.search_filters.tags.includes(tag.id)) {
                    this.search_filters.tags.push(tag.id);
                }
            });
            this.search();
        },
        openTagFilterDialog: function() {
            this.facet_menu = null;
            this.dialog_tag_filter = true;
        },
        getUsersList: async function() {
          vm = this;
          let url = CI.site_url + '/api/share/users';
          let response = await axios.get(url);

          if (response.status == 200) {
            return response.data.users;
          }

          return response.data;
        },
        getProjectSharedUsers: async function(project_id) {
          let vm = this;
          let url = CI.site_url + '/api/share/list/' + project_id;

          let response = await axios.get(url);

          if (response.status == 200) {
            return response.data.users;
          }

          throw new Error(response);
        },
        hasProjectAdminAccess: async function(project_id) {
          let vm = this;
          let url = CI.site_url + '/api/editor/has_admin_access/' + project_id;

          try{
            let response = await axios.get(url);

            if (response.status == 200) {
              if (response.data.access=='admin'){
                return true;
              }
            }
        } catch (e) {}
          return false;

        },
        getProjectAccessPermissions: async function(project_id) {
          let vm = this;
          let url = CI.site_url + '/api/editor/access_permissions/' + project_id;

          let response = await axios.get(url);

          if (response.status == 200) {
            return response.data.access;
          }

          throw new Error(response);
        },                
        // the header checkbox: projects ticked on other pages stay ticked
        toggleProjectSelection: function(checked) {
          const page_ids = this.Projects.map(project => project.id);
          const others = this.selected_projects.filter(id => page_ids.indexOf(id) === -1);
          this.selected_projects = checked ? others.concat(page_ids) : others;
        },
        toggleProjectDetails: function(project_id) {
          let idx = this.collapsible_list.indexOf(project_id);
          if (idx == -1) {
            this.collapsible_list.push(project_id);
          } else {
            this.collapsible_list.splice(idx, 1);
          }
        },
        isProjectDetailsOpen: function(project_id) {
          let idx = this.collapsible_list.indexOf(project_id);
          if (idx == -1) {
            return false;
          }
          return true;
        },
        addProjectToCollection: async function(project_id) {
          try {
            let collections = await this.getCollectionsList();
            this.dialog_share_collection_options = {
              'collections': collections,
              'projects': [project_id]
            };
            this.dialog_share_collection = true;
          } catch (e) {
            console.log("shareProject error", e);
            await this.$alert(this.$extractErrorMessage(e), { 
              title: "Failed",
              color: 'error' 
            });
          }
        },
        manageProjectCollections: async function(project_id) 
        {
          //get collections for the project
          let project = this.Projects.find(x => x.id == project_id);
          if (!project){
            return false;
          }

          if (!project.collections){
            await this.$alert("No collections found for this project", { color: 'info' });
            return false;
          }

          this.dialog_manage_collections_options = {
            'project_id': project_id,
            'collections': project.collections.map(collection => Object.assign({}, collection, {path: this.collectionPath(collection)}))
          };
          this.dialog_manage_collections = true;
        },
        manageProjectTags: function (project_id) {
          var project = this.Projects.find(function (x) { return x.id == project_id; });
          if (!project) return;
          this.dialog_manage_tags_options = {
            project_id: project_id,
            tags: project.tags || []
          };
          this.dialog_manage_tags = true;
        },
        addProjectsToCollection: async function() {
          try {
            if (this.selected_projects.length == 0) {
              await this.$alert(this.$t("select_atleast_one_project"), { color: 'warning' });
              return false;
            }

            let collections = await this.getCollectionsList();

            this.dialog_share_collection_options = {
              'collections': collections,
              'projects': this.selected_projects
            };

            this.dialog_share_collection = true;
            console.log(this.dialog_share_collection);

          } catch (e) {
            console.log("shareProject error", e);
            await this.$alert(this.$extractErrorMessage(e), { 
              title: "Failed",
              color: 'error' 
            });
          }
        },
        getCollectionsList: async function() {
          vm = this;
          let url = CI.site_url + '/api/collections/tree';
          let response = await axios.get(url);

          if (response.status == 200) {
            return response.data.collections;
          }

          return response.data;
        },
        OnAddProjectsToCollection: async function(obj) {
          try {
            let vm = this;

            let form_data = obj;
            let url = CI.site_url + '/api/collections/add_projects';

            let response = await axios.post(url,
              form_data
            );
            
            this.dialog_share_collection = false;
            this.loadProjects();
          } catch (e) {
            console.log("addProjectsToCollection error", e);
            await this.$alert(this.$extractErrorMessage(e), { 
              title: "Failed to add projects",
              color: 'error' 
            });
          }
        },
        removeFromCollection: async function(project_id, collection_id) {
          let confirmed = await this.$confirm(this.$t("confirm_remove_project_from_collection"));
          if (!confirmed) {
            return false;
          }

          try {
            let vm = this;

            let form_data = {
              'projects': project_id,
              'collections': collection_id
            };
            let url = CI.site_url + '/api/collections/remove_projects/';

            let response = await axios.post(url,
              form_data
            );

            this.loadProjects();
          } catch (e) {
            console.log("removeCollection error", e);
            await this.$alert(this.$extractErrorMessage(e), { 
              title: "Failed to remove",
              color: 'error' 
            });
          }
        },
        openImportDialog: function() {
          this.resetImportDialogState();
          this.dialog_import_project = true;
        },
        closeImportDialog: function() {
          if (this.import_project_loading) {
            return;
          }
          this.dialog_import_project = false;
          this.resetImportDialogState();
        },
        onImportDialogOutsideClick: function() {
          if (this.import_project_loading) {
            return;
          }
          this.closeImportDialog();
        },
        resetImportDialogState: function() {
          this.import_dialog_step = 'form';
          this.import_project_loading = false;
          this.import_file_errors = null;
          this.import_upload_id = null;
          this.import_upload_percent = 0;
          this.import_upload_show_progress = false;
          this.import_status_message = '';
          this.import_conflict_package_idno = '';
          this.import_conflict_existing_sid = null;
        },
        importProject: async function(){
            if (this.import_project_type && this.import_project_type.value){
              // type validated below
            }
            else{
              await this.$alert(this.$t("select_project_type"), { color: 'warning' });
              return false;
            }

            if (!this.import_file)
            {
                await this.$alert(this.$t("select_file_to_import"), { color: 'warning' });
                return false;
            }

            if (typeof ResumableChunkUploader === 'undefined') {
                await this.$alert('ResumableChunkUploader is not loaded', { color: 'error' });
                return false;
            }

            const vm = this;
            this.import_dialog_step = 'form';
            this.import_file_errors = null;
            this.import_project_loading = true;
            this.import_upload_show_progress = false;
            this.import_upload_percent = 0;
            this.import_status_message = this.$t('import_project_uploading');
            this.import_upload_id = null;

            try {
              const chunkResult = await ResumableChunkUploader.uploadFileChunks(this.import_file, {
                fileType: 'import_project',
                uploadMetadata: {
                  purpose: 'import_project',
                  allowed_types: 'json,jsonl,xml,zip'
                },
                onInitializing: function(isInit) {
                  vm.import_upload_show_progress = false;
                  if (isInit) {
                    vm.import_status_message = vm.$t('import_project_uploading');
                  }
                },
                onProgress: function(p) {
                  vm.import_upload_show_progress = true;
                  vm.import_upload_percent = p.progress;
                  vm.import_status_message = vm.$t('import_project_uploading_progress', {
                    uploaded: p.uploaded_chunks,
                    total: p.total_chunks,
                    percent: p.progress
                  });
                }
              });

              vm.import_upload_id = chunkResult.upload_id;
              vm.import_status_message = vm.$t('import_project_previewing');

              const previewForm = new FormData();
              previewForm.append('upload_id', chunkResult.upload_id);
              previewForm.append('type', vm.import_project_type.value);

              let previewResponse;
              try {
                previewResponse = await axios.post(siteApiUrl('api/importproject/preview'), previewForm);
              } catch (previewError) {
                if (previewError.response && previewError.response.status === 409) {
                  vm.showImportConflictDialog(previewError.response.data, chunkResult.upload_id);
                  return;
                }
                throw previewError;
              }

              await vm.runImportWithUploadId(chunkResult.upload_id, 'fail');
            } catch (e) {
              vm.import_file_errors = e;
              vm.import_project_loading = false;
              console.log("importProject error", e);
            }
        },
        importProjectAnyway: async function() {
          if (!this.import_upload_id) {
            return;
          }
          const vm = this;
          vm.import_file_errors = null;
          try {
            await vm.runImportWithUploadId(vm.import_upload_id, 'assign_new_idno');
          } catch (e) {
            vm.import_file_errors = e;
          }
        },
        cancelImportConflict: function() {
          if (this.import_project_loading) {
            return;
          }
          this.import_dialog_step = 'form';
          this.import_upload_id = null;
          this.import_conflict_package_idno = '';
          this.import_conflict_existing_sid = null;
          this.import_file_errors = null;
        },
        showImportConflictDialog: function(conflictData, uploadId) {
          this.import_upload_id = uploadId;
          this.import_conflict_package_idno = conflictData.package_idno || (conflictData.package && conflictData.package.idno) || '';
          const existing = conflictData.existing_project;
          this.import_conflict_existing_sid = (existing && existing.sid) ? parseInt(existing.sid, 10) : null;
          if (this.import_conflict_existing_sid && isNaN(this.import_conflict_existing_sid)) {
            this.import_conflict_existing_sid = null;
          }
          this.import_dialog_step = 'conflict';
          this.import_project_loading = false;
          this.import_status_message = '';
          this.import_upload_show_progress = false;
          this.import_file_errors = null;
        },
        runImportWithUploadId: async function(uploadId, onIdnoConflict) {
          const vm = this;
          const formData = new FormData();
          formData.append('upload_id', uploadId);
          formData.append('type', vm.import_project_type.value);
          formData.append('on_idno_conflict', onIdnoConflict);

          vm.import_project_loading = true;
          vm.import_upload_show_progress = false;
          vm.import_status_message = vm.$t('import_project_importing');

          try {
            const response = await axios.post(siteApiUrl('api/importproject/'), formData);

            if (response.data && response.data.idno_reassigned) {
              const studyIdno = response.data.study_idno || response.data.package_idno || vm.import_conflict_package_idno;
              await vm.$alert(
                vm.$t('import_project_success_reassigned', {
                  idno: response.data.idno,
                  study_idno: studyIdno
                }),
                { color: 'success' }
              );
            }

            vm.dialog_import_project = false;
            vm.resetImportDialogState();
            vm.dialog_import_project_key++;
            vm.import_file = null;
            vm.loadProjects();

            if (response.data && response.data.sid) {
              const openReport = response.data.open_import_report;
              vm.EditProject(response.data.sid, openReport ? { hash: '/import-report' } : null);
            }
          } catch (e) {
            vm.import_file_errors = e;
            throw e;
          } finally {
            vm.import_project_loading = false;
            vm.import_upload_show_progress = false;
            vm.import_status_message = '';
          }
        },
        formatImportError: function(err) {
          if (!err) {
            return '';
          }
          const data = err.response && err.response.data ? err.response.data : null;
          if (!data) {
            return err.message || String(err);
          }
          if (typeof data === 'string') {
            return data;
          }
          if (data.errors) {
            return typeof data.errors === 'string' ? data.errors : JSON.stringify(data.errors);
          }
          if (data.message) {
            return data.message;
          }
          return JSON.stringify(data);
        },
        projectSubInfo: function(project){
          let info=[];
          if (project.nation){
            info.push(project.nation);
          }
          
          if (project.year_start && project.year_end && 
              project.year_start!=project.year_end && 
              project.year_start!=0 && project.year_end!=0
            ){
            info.push(project.year_start + "-" + project.year_end);
          }
          else if (project.year_start && project.year_start!=0){
            info.push(project.year_start);
          }
          else if (project.year_end && project.year_end!=0){
            info.push(project.year_end);
          }
          return info.join(", ");
        }

      }
    })
  </script>

  <?php $this->load->view('common/analytics'); ?>
</body>

</html>