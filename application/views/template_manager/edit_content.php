<!-- overview: shown when the root of the tree is selected -->
<div v-if="ActiveNode && ActiveNode.type === 'template_root'" class="tm-overview">

    <!-- facts -->
    <v-card class="page-card">
        <dl class="ov-facts tm-ov-facts">
            <div class="ov-fact">
                <dt>{{ $t('template_uid') }}</dt>
                <dd class="ov-idno">
                    <span class="ov-mono">{{ user_template_info.uid }}</span>
                    <button type="button" class="ov-edit" @click="copyTemplateUid" :title="$t('copy')" :aria-label="$t('copy') + ' UID'"><v-icon small>mdi-content-copy</v-icon></button>
                    <button v-if="isEditable" type="button" class="ov-edit" @click="changeTemplateUid" :title="$t('change_template_uid')" :aria-label="$t('change_template_uid')"><v-icon small>mdi-pencil-outline</v-icon></button>
                </dd>
            </div>
            <div class="ov-fact">
                <dt>{{ $t('type') }}</dt>
                <dd>{{ templateTypeName }}</dd>
            </div>
            <div class="ov-fact">
                <dt>{{ $t('template_kind') }}</dt>
                <dd>{{ $t('template_kind_' + templateKind) }}</dd>
            </div>
            <div class="ov-fact">
                <dt>{{ $t('language') }}</dt>
                <dd>{{ (user_template_info.lang || '—').toUpperCase() }}</dd>
            </div>
            <div class="ov-fact">
                <dt>{{ $t('version') }}</dt>
                <dd>{{ user_template_info.version || '—' }}</dd>
            </div>
            <div class="ov-fact" v-if="user_template_info.owner_name">
                <dt>{{ $t('owner') }}</dt>
                <dd>{{ user_template_info.owner_name }}</dd>
            </div>
            <div class="ov-fact" v-if="user_template_info.organization">
                <dt>{{ $t('organisation') }}</dt>
                <dd>{{ user_template_info.organization }}</dd>
            </div>
            <div class="ov-fact" v-if="user_template_info.created">
                <dt>{{ $t('created') }}</dt>
                <dd>{{ formatDate(user_template_info.created) }}</dd>
            </div>
            <div class="ov-fact" v-if="user_template_info.changed">
                <dt>{{ $t('template_changed_on') }}</dt>
                <dd>
                    {{ formatDate(user_template_info.changed) }}
                    <span v-if="user_template_info.changed_by_name" class="ov-muted">{{ $t('by') }} {{ user_template_info.changed_by_name }}</span>
                </dd>
            </div>
        </dl>
    </v-card>

    <div class="tm-ov-columns">
        <div class="tm-ov-col">

            <!-- structure -->
            <v-card class="page-card">
                <div class="page-card-head">
                    <h6 class="page-card-title">{{ $t('template_structure') }}</h6>
                </div>
                <div class="tm-ov-stats">
                    <div class="tm-ov-stat"><b>{{ templateStats.containers }}</b><span>{{ $t('template_stat_groups') }}</span></div>
                    <div class="tm-ov-stat"><b>{{ templateStats.sections }}</b><span>{{ $t('template_stat_sections') }}</span></div>
                    <div class="tm-ov-stat"><b>{{ templateStats.fields }}</b><span>{{ $t('template_stat_fields') }}</span></div>
                    <div class="tm-ov-stat"><b>{{ templateStats.custom }}</b><span>{{ $t('template_stat_custom') }}</span></div>
                </div>
            </v-card>

            <!-- checks -->
            <v-card class="page-card">
                <div class="page-card-head">
                    <h6 class="page-card-title">
                        {{ $t('template_checks') }}
                        <span v-if="templateIssueCount" class="page-group-count">{{ templateIssueCount }}</span>
                    </h6>
                </div>
                <div class="ov-card-body">
                    <div v-if="!templateIssueCount" class="tm-ov-ok">
                        <v-icon small color="success">mdi-check-circle-outline</v-icon>{{ $t('template_no_issues') }}
                    </div>

                    <div v-if="MissingSectionContainers && MissingSectionContainers.length > 0" class="tm-ov-check">
        <label for="name" class="mb-2 d-block">
            
            <v-icon color="warning">mdi-alert-circle</v-icon>
            <strong>{{$t("missing_section_containers")}}</strong>
        </label>
        <div class="text-secondary font-small mb-2">{{$t("add_missing_section_containers_help")}}</div>
        <div class="border bg-light p-3">        
            <div v-for="container in MissingSectionContainers" :key="container.key" class="d-flex align-items-center justify-content-between border-bottom pb-2 mb-2" style="padding: 8px;">
                <div class="flex-grow-1">
                    <strong>{{container.title || container.key}}</strong>
                    <div class="text-secondary font-small" style="font-size: 0.875rem;">{{container.key}}</div>
                    <div v-if="container.help_text" class="text-secondary font-small mt-1" style="font-size: 0.75rem;">{{container.help_text}}</div>
                </div>
                <div>
                    <v-icon 
                        v-if="!isItemInUse(container.key) && isEditable"
                        color="#007bff" 
                        @click="addSectionContainer(container)"
                        style="cursor: pointer;"
                        title="Add section container"
                    >
                        mdi-plus-box
                    </v-icon>
                    <v-icon 
                        v-else
                        color="grey"
                        title="Already added or no edit access"
                    >
                        mdi-checkbox-marked
                    </v-icon>
                </div>
            </div>
        </div>
                    </div>

                    <div v-if="FieldsDirectlyUnderSectionContainer && FieldsDirectlyUnderSectionContainer.length > 0" class="tm-ov-check">
        <label class="mb-2 d-block">
            <v-icon color="warning">mdi-alert-circle</v-icon>
            <strong>{{$t("fields_directly_under_section_container")}}</strong>
        </label>
        <div class="text-secondary font-small mb-2">{{$t("fields_directly_under_section_container_help")}}</div>
        <div class="border bg-light p-3">
            <div
                v-for="issue in FieldsDirectlyUnderSectionContainer"
                :key="'direct-field:' + issue.container_key + ':' + issue.field_key"
                class="d-flex align-items-center justify-content-between border-bottom pb-2 mb-2"
                style="padding: 8px; cursor: pointer;"
                @click="selectTemplateNodeByKey(issue.select_key)"
            >
                <div class="flex-grow-1">
                    <strong>{{issue.field_title || issue.field_key}}</strong>
                    <div class="text-secondary font-small" style="font-size: 0.875rem;">{{issue.field_key}}</div>
                    <div class="text-secondary font-small" style="font-size: 0.8125rem;">
                        {{issue.container_title || issue.container_key}}
                    </div>
                    <div class="text-danger font-small mt-1" style="font-size: 0.75rem;">{{issue.message}}</div>
                </div>
                <div>
                    <v-icon color="#007bff" title="Open field">mdi-chevron-right</v-icon>
                </div>
            </div>
        </div>
                    </div>

                    <div v-if="TemplateValidationIssues && TemplateValidationIssues.length > 0" class="tm-ov-check">
        <label class="mb-2 d-block">
            <v-icon color="warning">mdi-alert-circle</v-icon>
            <strong>{{$t("invalid_template_keys")}}</strong>
        </label>
        <div class="text-secondary font-small mb-2">{{$t("invalid_template_keys_help")}}</div>
        <div class="border bg-light p-3">
            <div
                v-for="issue in TemplateValidationIssues"
                :key="issue.issue_type + ':' + issue.key + ':' + (issue.code || '') + ':' + issue.message"
                class="d-flex align-items-center justify-content-between border-bottom pb-2 mb-2"
                style="padding: 8px; cursor: pointer;"
                @click="selectTemplateNodeByKey(issue.select_key)"
            >
                <div class="flex-grow-1">
                    <strong>{{issue.title || issue.key}}</strong>
                    <span v-if="issue.issue_type === 'enum_mismatch'" class="badge badge-warning ml-2">{{$t("issue_type_enum_mismatch")}}</span>
                    <span v-else-if="issue.issue_type === 'invalid_key'" class="badge badge-secondary ml-2">{{$t("issue_type_invalid_key")}}</span>
                    <div class="text-secondary font-small" style="font-size: 0.875rem;">{{issue.key}}</div>
                    <div class="text-danger font-small mt-1" style="font-size: 0.75rem;">{{issue.message}}</div>
                </div>
                <div>
                    <v-icon color="#007bff" title="Open field">mdi-chevron-right</v-icon>
                </div>
            </div>
        </div>
                    </div>
                </div>
            </v-card>

            <!-- project editor modules -->
            <v-card v-if="applicableEditorProjectModules.length > 0" class="page-card">
                <div class="page-card-head">
                    <h6 class="page-card-title">{{ $t('project_editor_modules') }}</h6>
                </div>
                <div class="ov-card-body tm-ov-modules">
        <label class="mb-2 d-block">
            <v-icon color="primary">mdi-view-dashboard-outline</v-icon>
            <strong>{{$t('project_editor_modules')}}</strong>
        </label>
        <div class="text-secondary font-small mb-2">{{$t('project_editor_modules_help')}}</div>
        <div class="border bg-light p-3">
            <div
                v-for="module in applicableEditorProjectModules"
                :key="module.id"
                class="border-bottom pb-1 mb-1"
                style="padding: 2px 0;"
            >
                <v-switch
                    :input-value="isEditorProjectModuleVisible(module)"
                    @change="setEditorProjectModuleVisible(module, $event)"
                    :label="editorProjectModuleLabel(module)"
                    hide-details
                    :disabled="!isEditable"
                    class="mt-0 mb-0"
                    dense
                ></v-switch>
            </div>
        </div>
                </div>
            </v-card>
        </div>

        <div class="tm-ov-col">

            <!-- usage -->
            <v-card class="page-card">
                <div class="page-card-head">
                    <h6 class="page-card-title">{{ $t('template_used_by') }}</h6>
                </div>
                <div class="ov-card-body">
                    <div class="ov-row">
                        <div class="ov-row-main">
                            <div class="ov-value">{{ templateUsageLabel }}</div>
                            <div v-if="user_template_info.version_count" class="ov-sub">{{ $t('template_versions_count', {count: user_template_info.version_count.toLocaleString()}) }}</div>
                        </div>
                    </div>
                    <div class="ov-row">
                        <div class="ov-row-main">
                            <div class="ov-value" v-if="user_template_info.default">
                                <v-icon small color="success">mdi-check-circle-outline</v-icon> {{ $t('template_is_default_for', {type: templateTypeName}) }}
                            </div>
                            <div class="ov-value ov-muted" v-else>{{ $t('template_not_default_for', {type: templateTypeName}) }}</div>
                        </div>
                        <v-btn v-if="canSetDefaultTemplate && !user_template_info.default" class="page-btn" outlined small @click="makeDefaultTemplate()">{{ $t('set_as_default') }}</v-btn>
                    </div>
                </div>
            </v-card>

            <!-- people -->
            <v-card v-if="isEditable" class="page-card">
                <div class="page-card-head">
                    <h6 class="page-card-title">
                        {{ $t('template_people') }}
                        <span v-if="overview_people.length" class="page-group-count">{{ overview_people.length + 1 }}</span>
                    </h6>
                    <div class="page-card-actions">
                        <v-btn class="page-btn" outlined small @click="dialog_share = true">
                            <v-icon small left>mdi-account-plus-outline</v-icon>{{ $t('share') }}
                        </v-btn>
                    </div>
                </div>
                <div class="ov-card-body">
                    <div class="ov-tags">
                        <span v-if="user_template_info.owner_name" class="ov-tag ov-person-tag">
                            <span class="ov-avatar">{{ personInitials(user_template_info.owner_name) }}</span>
                            <span>{{ user_template_info.owner_name }}</span>
                            <span class="ov-role is-admin">{{ $t('owner') }}</span>
                        </span>
                        <span v-for="person in overview_people" :key="person.user_id" class="ov-tag ov-person-tag" :title="person.email">
                            <span class="ov-avatar">{{ personInitials(person.display_name || person.username) }}</span>
                            <span>{{ person.display_name || person.username }}</span>
                            <span v-if="person.permissions === 'admin' || person.permissions === 'edit'" class="ov-role" :class="'is-' + person.permissions">{{ roleLabel(person.permissions) }}</span>
                        </span>
                    </div>
                    <div v-if="!overview_people.length" class="ov-empty">{{ $t('template_not_shared') }}</div>
                </div>
            </v-card>

            <!-- recent changes -->
            <v-card v-if="isEditable" class="page-card">
                <div class="page-card-head">
                    <h6 class="page-card-title">{{ $t('template_recent_changes') }}</h6>
                    <div class="page-card-actions" v-if="overview_revisions_total">
                        <v-btn class="page-btn" outlined small @click="dialog_revisions = true">{{ $t('template_all_revisions') }}</v-btn>
                    </div>
                </div>
                <div class="ov-card-body">
                    <div v-if="!overview_revisions.length" class="ov-empty">{{ $t('template_no_revisions') }}</div>
                    <div v-for="entry in overview_revisions" :key="entry.id" class="ov-row">
                        <span class="ov-avatar">{{ personInitials(entry.user_name || entry.username || '?') }}</span>
                        <div class="ov-row-main">
                            <div class="ov-value">{{ entry.user_name || entry.username || $t('unknown') }}</div>
                            <div class="ov-sub" :title="revisionDateTitle(entry.created)">{{ revisionDateLabel(entry.created) }}</div>
                        </div>
                    </div>
                </div>
            </v-card>

            <!-- description -->
            <v-card class="page-card">
                <div class="page-card-head">
                    <h6 class="page-card-title">{{ $t('description') }}</h6>
                    <div class="page-card-actions">
                        <v-btn class="page-btn" outlined small @click="selectTemplateDescription()">
                            <v-icon small left>{{ isEditable ? 'mdi-pencil-outline' : 'mdi-eye-outline' }}</v-icon>{{ isEditable ? $t('edit') : $t('view') }}
                        </v-btn>
                    </div>
                </div>
                <div class="ov-card-body">
                    <div v-if="user_template_info.description" class="tm-ov-text" dir="auto">{{ user_template_info.description }}</div>
                    <div v-else class="ov-empty">{{ $t('template_no_description') }}</div>
                </div>
            </v-card>
        </div>
    </div>
</div>

<!-- Show description editing when description node is selected -->
<div v-if="ActiveNode && ActiveNode.type === 'template_description'">
    <div class="tm-p-head">
        <span class="tm-p-icon"><v-icon>mdi-ballot-outline</v-icon></span>
        <div style="min-width:0">
            <h2>{{$t('description')}}</h2>
            <div class="tm-p-type">{{ user_template_info.name }}</div>
        </div>
    </div>

    <div class="mb-3">
      <label class="mb-1 d-block">{{$t('type')}}</label>
      <v-text-field
        v-model="user_template_info.data_type"
        disabled
        outlined
        dense
        hide-details
      ></v-text-field>
    </div>

    <div class="mb-3">
      <label class="mb-1 d-block">{{$t('language')}}</label>
      <v-text-field
        v-model="user_template_info.lang"
        placeholder="EN"
        maxlength="30"
        outlined
        dense
        hide-details
        :disabled="!isEditable"
      ></v-text-field>
    </div>

    <div class="mb-3">
      <label class="mb-1 d-block">{{$t('name')}}</label>
      <v-text-field
        v-model="user_template_info.name"
        maxlength="150"
        outlined
        dense
        hide-details
        :disabled="!isEditable"
      ></v-text-field>
    </div>

    <div class="mb-3">
      <label class="mb-1 d-block">{{$t('version')}}</label>
      <v-text-field
        v-model="user_template_info.version"
        maxlength="50"
        outlined
        dense
        hide-details
        :disabled="!isEditable"
      ></v-text-field>
    </div>

    <div class="mb-3">
      <label class="mb-1 d-block">{{$t('organisation')}}</label>
      <v-text-field
        v-model="user_template_info.organization"
        maxlength="150"
        outlined
        dense
        hide-details
        :disabled="!isEditable"
      ></v-text-field>
    </div>

    <div class="mb-3">
      <label class="mb-1 d-block">{{$t('author')}}</label>
      <v-text-field
        v-model="user_template_info.author"
        maxlength="150"
        outlined
        dense
        hide-details
        :disabled="!isEditable"
      ></v-text-field>
    </div>

    <div class="mb-3">
      <label class="mb-1 d-block">{{$t('description')}}</label>
      <v-textarea
        v-model="user_template_info.description"
        maxlength="1000"
        outlined
        rows="8"
        hide-details
        :disabled="!isEditable"
      ></v-textarea>
    </div>

    <div class="mb-3">
      <label class="mb-1 d-block">{{$t('instructions')}}</label>
      <span style="font-size:12px;color:gray">Markdown<a href="https://www.markdownguide.org/cheat-sheet/" target="_blannk"><v-icon style="font-size:14px;">mdi-open-in-new</v-icon> </a></span>
      <v-textarea
        v-model="user_template_info.instructions"
        outlined
        rows="12"
        hide-details
        class="mt-2"
        :disabled="!isEditable"
      ></v-textarea>
    </div>
</div>

<!--heading: what is selected-->
<div v-if="ActiveNode && (ActiveNode.key || ActiveNode.prop_key) && ActiveNode.type !== 'template_root' && ActiveNode.type !== 'template_description'" class="tm-p-head">
    <span class="tm-p-icon"><v-icon>{{ nodeTypeIcon(ActiveNode) }}</v-icon></span>
    <div style="min-width:0">
        <h2>{{ ActiveNode.title || ActiveNode.key || ActiveNode.prop_key }}</h2>
        <div class="tm-p-type">{{ ActiveNode.type }}</div>
    </div>
</div>

<!--key editing / display-->
    <div class="mb-3" v-if="ActiveNode && (ActiveNode.key || ActiveNode.prop_key) && !ActiveNodeIsProp && ActiveNode.type !== 'template_root' && ActiveNode.type !== 'template_description'">

        <vue-custom-key-field
            :field="ActiveNode" 
            :key="ActiveNode.key"
            :value="ActiveNode.key"
            @input="UpdateActiveNodeKey"
            >
        </vue-custom-key-field>
    </div>


<!--item-->
<div v-if="ActiveNode && (ActiveNode.key || ActiveNode.prop_key) && ActiveNode.type !== 'template_root' && ActiveNode.type !== 'template_description'">

<!--section container fields - only show for non-prop nodes -->
<div v-if="ActiveNode && !ActiveNodeIsProp" class="mb-3">
    <label class="mb-1 d-block">{{$t('label')}}</label>
    <v-text-field
        v-model="ActiveNode.title"
        @input="markDirty"
        placeholder="Label"
        outlined
        dense
        hide-details
        :disabled="!isEditable"
    ></v-text-field>
</div>
<div v-if="ActiveNode && !ActiveNodeIsProp && ActiveNode.key && coreTemplateParts[ActiveNode.key]" class="tm-hint mt-n2 mb-3"><span>Original label: {{coreTemplateParts[ActiveNode.key].title}}</span><span>Name: {{ActiveNode.key}}</span><span>Type: {{ActiveNode.type}}</span></div>

<div v-if="ActiveNode && !ActiveNodeIsProp && (ActiveNode.type=='section' || ActiveNode.type=='section_container' || ActiveNode.type=='nested_array')" class="mb-3">
    <label class="mb-1 d-block">{{$t('type')}}</label>
    <v-text-field
        v-model="ActiveNode.type"
        disabled
        outlined
        dense
        hide-details
    ></v-text-field>
</div>
<div v-else-if="ActiveNode && !ActiveNodeIsProp" class="mb-3">
    <label class="mb-1 d-block">{{$t('type')}}</label>
    <v-select
        v-model="ActiveNode.type"
        @change="markDirty"
        :items="field_types"
        outlined
        dense
        hide-details
        :disabled="!isEditable"
    ></v-select>
</div>

<v-row v-if="ActiveNode && !ActiveNodeIsProp" class="mb-3">
    <v-col cols="auto">
        <v-checkbox
            v-if="ActiveNode.type!=='section' &&  ActiveNode.type!=='section_container'"
            v-model="ActiveNode.is_required"
            @change="markDirty"
            :label="$t('required')"
            hide-details
            :disabled="!isEditable"
        ></v-checkbox>
    </v-col>

    <v-col cols="auto">
        <v-checkbox
            v-if="ActiveNode.type!=='section' &&  ActiveNode.type!=='section_container'"
            v-model="ActiveNode.is_recommended"
            @change="markDirty"
            :label="$t('recommended')"
            hide-details
            :disabled="!isEditable"
        ></v-checkbox>
    </v-col>

    <v-col cols="auto">
        <v-checkbox
            v-if="ActiveNode.type!=='section' &&  ActiveNode.type!=='section_container'"
            v-model="ActiveNode.is_private"
            @change="markDirty"
            :label="$t('private')"
            hide-details
            :disabled="!isEditable"
        ></v-checkbox>
    </v-col>

    <v-col cols="auto">
        <v-checkbox
            v-if="ActiveNode.type!=='section' &&  ActiveNode.type!=='section_container'"
            v-model="ActiveNode.is_readonly"
            @change="markDirty"
            :label="$t('readonly')"
            hide-details
            :disabled="!isEditable"
        ></v-checkbox>
    </v-col>
</v-row>

<div v-if="ActiveNode && (ActiveNode.key || ActiveNode.prop_key) && !ActiveNodeIsProp" class="mb-3">
    <label class="mb-1 d-block">{{$t('description')}}</label>
    <v-textarea
        v-model="ActiveNode.help_text"
        @input="markDirty"
        outlined
        rows="8"
        hide-details
        :disabled="!isEditable"
    ></v-textarea>
</div>
<div v-if="ActiveNode && (ActiveNode.key || ActiveNode.prop_key) && !ActiveNodeIsProp && ActiveNode.key" class="tm-hint mt-n2 mb-4">
    <div>{{$t("original_description")}}:</div>
    <div v-if="coreTemplatePartsHelpText(coreTemplateParts[ActiveNode.key])">            
        <div style="white-space: pre-wrap;">{{coreTemplatePartsHelpText(coreTemplateParts[ActiveNode.key])}}</div>
    </div>
    <div v-else>{{$t("na")}}</div>
</div>


<!-- Removed props-treeview - all properties are now accessible from main sidebar tree -->

<!-- Show prop editing interface when a prop is selected from main tree -->
<!-- Only show prop-edit if this is actually a prop (inside an array's props array), not just a field with prop_key -->
<div class="mt-2 pb-5" v-if="ActiveNode && ActiveNode.prop_key && ActiveNodeIsProp">
    <!-- Use prop-edit component for individual prop editing -->
    <prop-edit 
        :key="ActiveNode.prop_key" 
        :parent="propParentNode"
        v-model="ActiveNode"
        @vocab-change="markDirty"
    ></prop-edit>
</div>

<template v-if="ActiveNode && ActiveNode.type!=='section_container' && ActiveNode.type!=='section' && !ActiveNodeIsProp && !ActiveNodeIsInsideNestedArray && ActiveNode.key">
    <v-tabs background-color="transparent" class="mb-5" :key="ActiveNode.key">
        <v-tab v-if="ActiveNode.key && isControlField(ActiveNode.type) == true">{{$t("display")}}</v-tab>
        <v-tab v-if="!ActiveArrayNodeIsNested"><span v-if="ActiveNodeVocabConfigured"><v-icon style="color:green;">mdi-circle-medium</v-icon></span>{{$t("controlled_vocabulary")}}</v-tab>
        <v-tab v-if="!ActiveArrayNodeIsNested || (ActiveNode && isControlField(ActiveNode.type) == true)"><span v-if="ActiveNode && ActiveNode.default"><v-icon style="color:green;">mdi-circle-medium</v-icon></span>{{$t("default")}}</v-tab>
        <v-tab v-if="ActiveNode && isControlField(ActiveNode.type)"><span v-if="ActiveNode && ActiveNode.rules && Object.keys(ActiveNode.rules).length>0"><v-icon style="color:green;">mdi-circle-medium</v-icon></span>{{$t("validation_rules")}}</v-tab>
        <v-tab>{{$t("json")}}</v-tab>

        <v-tab-item class="p-3 tab-display" v-if="ActiveNode.key && isControlField(ActiveNode.type) == true">
            <!--display-->
            <div v-if="ActiveNode.type!='simple_array'" class="mb-3">
                <label class="mb-1 d-block">{{$t('data_type')}}</label>
                <v-select
                    v-model="ActiveNode.type"
                    @change="markDirty"
                    :items="field_data_types"
                    outlined
                    dense
                    hide-details
                    :disabled="!isEditable"
                ></v-select>
            </div>

            <div class="mb-3">
                <label class="mb-1 d-block">{{$t('display')}}</label>
                <v-select
                    v-model="ActiveNode.display_type"
                    @change="markDirty"
                    :items="field_display_types"
                    outlined
                    dense
                    hide-details
                    :disabled="!isEditable"
                ></v-select>
            </div>

            <div v-if="ActiveNode.display_type=='textarea'" class="mb-3">
                <label class="mb-1 d-block">{{$t("field_content_format")}}</label>
                <div class="text-secondary font-small mb-2">{{$t("field_content_format_help")}}</div>
                <v-select
                    v-model="ActiveNode.content_format"
                    @change="markDirty"
                    :items="[{ value: '', text: 'None' }, ...Object.keys(field_content_formats).map(key => ({ value: key, text: field_content_formats[key] }))]"
                    item-text="text"
                    item-value="value"
                    outlined
                    dense
                    hide-details
                    :disabled="!isEditable"
                ></v-select>
            </div>

            <div v-if="ActiveNode.display_type=='date'" class="mb-3">
                <label class="mb-1 d-block">{{$t("field_date_format")}}</label>
                <div class="text-secondary font-small mb-2">{{$t("field_date_format_help")}}</div>
                <v-select
                    :value="getNodeDateFormat(ActiveNode)"
                    @change="setNodeDateFormat(ActiveNode, $event)"
                    :items="field_date_formats"
                    item-text="text"
                    item-value="value"
                    outlined
                    dense
                    hide-details
                    :disabled="!isEditable"
                ></v-select>
            </div>

            <!--end display -->
        </v-tab-item>

        <v-tab-item class="p-3 tab-cv" v-if="!ActiveArrayNodeIsNested">
            <!-- controlled vocab -->
            <template >
            <div class="mb-3" >
                <label for="controlled_vocab">{{$t("controlled_vocabulary")}}</label>
                <div class="template-controlled-vocabulary-panel">


                    <template-controlled-vocabulary
                        v-if="ActiveNode && ActiveNode.key && ActiveNode.type !== 'template_root' && ActiveNode.type !== 'template_description'"
                        :key="ActiveNode.key + '-cv'"
                        :field-node="ActiveNode"
                        :schema-field="ActiveNodeSchemaField"
                        :data-type="TemplateDataType"
                        :disabled="!isEditable"
                        @change="markDirty"
                    ></template-controlled-vocabulary>
                </div>

            </div>
            </template>
            <!-- end controlled vocab -->
        </v-tab-item>
        <v-tab-item class="p-3 tab-default" v-if="!ActiveArrayNodeIsNested || (ActiveNode && isControlField(ActiveNode.type) == true)">
            <!-- default -->
            <template >
                <div class="mb-3" >
                    <label for="controlled_vocab">{{$t("default")}}</label>
                    <div class="bg-white" style="max-height:300px;overflow:auto;" v-if="ActiveNode && ActiveNode.type=='array'">
                        
                        <table-grid-component
                            v-if="ActiveNode && ActiveNode.key"
                            :key="ActiveNode.key"
                            :columns="ActiveNodeControlledVocabColumns" 
                            v-model="ActiveNode.default"                            
                            class="border m-2 pb-2"
                        ></table-grid-component>

                    </div>
                    <div class="bg-white" v-else>
                        
                        <v-textarea
                            v-if="ActiveNode && ActiveNode.type=='textarea'"
                            v-model="ActiveNode.default"
                            outlined
                            rows="8"
                            hide-details
                            class="mt-2"
                            :disabled="!isEditable"
                        ></v-textarea>
                        <v-select
                            v-else-if="ActiveNode && ActiveNode.type=='boolean'"
                            v-model="ActiveNode.default"
                            :items="['true', 'false']"
                            dense 
                            outlined
                            clearable
                            hide-details
                            class="mt-2"
                            :disabled="!isEditable"
                        ></v-select>
                        <v-text-field
                            v-else
                            dense 
                            outlined
                            clearable
                            v-model="ActiveNode.default"
                            hide-details
                            class="mt-2"
                            :disabled="!isEditable"
                        ></v-text-field>
                    </div>
                </div>
            </template>
            <!-- end default -->
        </v-tab-item>
        <v-tab-item class="p-3 tab-rules" v-if="ActiveNode && isControlField(ActiveNode.type)">
            <div class="mb-3" >
                <label for="controlled_vocab">{{$t("validation_rules")}}</label>
                <div class="bg-white border">
                    <validation-rules-component @update:value="RulesUpdate"  v-model="ActiveNode.rules"  class="m-2 pb-2" />
                </div>
            </div>
        </v-tab-item>

        <v-tab-item class="p-3 tab-json">
            <div class="mb-3" >
                <label for="controlled_vocab">{{$t("json")}}</label>
                <div class="bg-white border" :style="ActiveNode && ActiveNode.type === 'nested_array' ? 'max-height: 300px; overflow-y: auto;' : ''">
                    <pre>{{ActiveNode}}</pre>
                </div>
            </div>
        </v-tab-item>
    </v-tabs>

</template>


<!-- available items: right sidebar (index.php) -->

<?php /*  [<pre>{{ActiveNode}}</pre>] */ ?>

</div>
<!-- end item -->