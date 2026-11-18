<script>
        Vue.use(Vuex)
        Vue.use(VueDeepSet)     

        window.bus = new Vue();//todo remove?

        Vue.mixin({
            methods: {
                normalizeClassID: function(class_id){
                    return class_id.replace(/\./g, "-");
                },
                nestedArrayToStringValue: function(arr, output='') 
                {
                    let vm=this;
                    if (Array.isArray(arr)) {
                        arr.forEach(function (item) {
                        output = vm.nestedArrayToStringValue(item, output);
                        });
                    } else {
                        if (typeof arr === 'object') {
                        let keys = Object.keys(arr);
                        keys.forEach(function (key) {
                            if (typeof arr[key] === 'object'){
                            output = vm.nestedArrayToStringValue(arr[key], output);
                            }else{
                            output+= " " + arr[key];
                            }            
                        });
                        }
                    }
                    return output.trim();
                },
                copyToClipBoard: function(textToCopy){
                    var text = textToCopy == null ? '' : String(textToCopy);
                    function copyWithExecCommand() {
                        var tmpTextField = document.createElement("textarea");
                        tmpTextField.value = text;
                        tmpTextField.setAttribute("readonly", "");
                        tmpTextField.style.position = "fixed";
                        tmpTextField.style.left = "-9999px";
                        tmpTextField.style.top = "0";
                        document.body.appendChild(tmpTextField);
                        tmpTextField.focus();
                        tmpTextField.select();
                        tmpTextField.setSelectionRange(0, text.length);
                        var ok = false;
                        try {
                            ok = document.execCommand("copy");
                        } finally {
                            tmpTextField.remove();
                        }
                        if (!ok) {
                            throw new Error("Unable to copy to the clipboard.");
                        }
                    }

                    if (window.isSecureContext && navigator.clipboard && typeof navigator.clipboard.writeText === "function") {
                        return navigator.clipboard.writeText(text).catch(function () {
                            try {
                                copyWithExecCommand();
                            } catch (e) {
                                throw new Error("Unable to copy to the clipboard.");
                            }
                        });
                    }

                    return new Promise(function (resolve, reject) {
                        try {
                            copyWithExecCommand();
                            resolve();
                        } catch (e) {
                            reject(new Error("Unable to copy to the clipboard."));
                        }
                    });
                },

                pasteFromClipBoard: function()
                {
                    var vm = this;
                    function fallback() {
                        return vm.promptPasteFromClipBoard();
                    }
                    try {
                        if (window.isSecureContext && navigator.clipboard && typeof navigator.clipboard.readText === "function") {
                            return navigator.clipboard.readText().catch(function () {
                                return fallback();
                            });
                        }
                    } catch (e) {
                        return fallback();
                    }
                    return fallback();
                },
                promptPasteFromClipBoard: function()
                {
                    return new Promise(function (resolve) {
                        var existing = document.getElementById("grid-paste-fallback");
                        if (existing) {
                            resolve(null);
                            return;
                        }

                        var overlay = document.createElement("div");
                        overlay.id = "grid-paste-fallback";
                        overlay.setAttribute("role", "presentation");
                        overlay.style.cssText = "position:fixed;top:0;right:0;bottom:0;left:0;background:rgba(0,0,0,.45);z-index:10000;display:flex;align-items:center;justify-content:center;padding:16px;";

                        var dialog = document.createElement("div");
                        dialog.setAttribute("role", "dialog");
                        dialog.setAttribute("aria-modal", "true");
                        dialog.setAttribute("aria-labelledby", "grid-paste-fallback-title");
                        dialog.style.cssText = "background:#fff;color:#212121;max-width:560px;width:100%;padding:16px 20px;border-radius:4px;box-shadow:0 8px 24px rgba(0,0,0,.25);";

                        var title = document.createElement("div");
                        title.id = "grid-paste-fallback-title";
                        title.textContent = "Paste values";
                        title.style.cssText = "font-size:16px;font-weight:600;margin-bottom:8px;";

                        var message = document.createElement("p");
                        message.textContent = "The browser could not read the clipboard. This happens on pages that are not HTTPS, and when clipboard access is blocked. Paste the values into the box below, then choose Apply.";
                        message.style.cssText = "margin:0 0 12px;font-size:14px;line-height:1.4;";

                        var textarea = document.createElement("textarea");
                        textarea.rows = 8;
                        textarea.setAttribute("aria-label", "Values to paste");
                        textarea.style.cssText = "width:100%;box-sizing:border-box;font-family:monospace;font-size:13px;padding:8px;";

                        var error = document.createElement("div");
                        error.setAttribute("role", "alert");
                        error.style.cssText = "color:#b00020;font-size:13px;min-height:18px;margin-top:6px;";

                        var actions = document.createElement("div");
                        actions.style.cssText = "display:flex;justify-content:flex-end;gap:8px;margin-top:8px;";

                        var cancelBtn = document.createElement("button");
                        cancelBtn.type = "button";
                        cancelBtn.textContent = "Cancel";
                        cancelBtn.style.cssText = "padding:6px 14px;cursor:pointer;";

                        var applyBtn = document.createElement("button");
                        applyBtn.type = "button";
                        applyBtn.textContent = "Apply";
                        applyBtn.style.cssText = "padding:6px 14px;cursor:pointer;background:#1976d2;color:#fff;border:0;border-radius:2px;";

                        function close(value) {
                            document.removeEventListener("keydown", onKey);
                            if (overlay.parentNode) {
                                overlay.parentNode.removeChild(overlay);
                            }
                            resolve(value);
                        }
                        function onKey(e) {
                            if (e.key === "Escape") {
                                e.preventDefault();
                                close(null);
                            }
                        }

                        cancelBtn.addEventListener("click", function () { close(null); });
                        applyBtn.addEventListener("click", function () {
                            if (!textarea.value || !String(textarea.value).trim()) {
                                error.textContent = "Nothing to paste.";
                                textarea.focus();
                                return;
                            }
                            close(textarea.value);
                        });
                        overlay.addEventListener("click", function (e) {
                            if (e.target === overlay) {
                                close(null);
                            }
                        });

                        actions.appendChild(cancelBtn);
                        actions.appendChild(applyBtn);
                        dialog.appendChild(title);
                        dialog.appendChild(message);
                        dialog.appendChild(textarea);
                        dialog.appendChild(error);
                        dialog.appendChild(actions);
                        overlay.appendChild(dialog);
                        document.body.appendChild(overlay);
                        document.addEventListener("keydown", onKey);
                        textarea.focus();
                    });
                },
                CSVToArray: function ( strData, strDelimiter )
                {
                    //source: https://gist.github.com/bennadel/9753411#file-code-1-htm
                    
                    // Check to see if the delimiter is defined. If not,
                    // then default to comma.
                    strDelimiter = (strDelimiter || ",");

                    // Create a regular expression to parse the CSV values.
                    var objPattern = new RegExp(
                        (
                            // Delimiters.
                            "(\\" + strDelimiter + "|\\r?\\n|\\r|^)" +

                            // Quoted fields.
                            "(?:\"([^\"]*(?:\"\"[^\"]*)*)\"|" +

                            // Standard fields.
                            "([^\"\\" + strDelimiter + "\\r\\n]*))"
                        ),
                        "gi"
                        );


                    // Create an array to hold our data. Give the array
                    // a default empty first row.
                    var arrData = [[]];

                    // Create an array to hold our individual pattern
                    // matching groups.
                    var arrMatches = null;


                    // Keep looping over the regular expression matches
                    // until we can no longer find a match.
                    while (arrMatches = objPattern.exec( strData )){

                        // Get the delimiter that was found.
                        var strMatchedDelimiter = arrMatches[ 1 ];

                        // Check to see if the given delimiter has a length
                        // (is not the start of string) and if it matches
                        // field delimiter. If id does not, then we know
                        // that this delimiter is a row delimiter.
                        if (
                            strMatchedDelimiter.length &&
                            strMatchedDelimiter !== strDelimiter
                            ){

                            // Since we have reached a new row of data,
                            // add an empty row to our data array.
                            arrData.push( [] );

                        }

                        var strMatchedValue;

                        // Now that we have our delimiter out of the way,
                        // let's check to see which kind of value we
                        // captured (quoted or unquoted).
                        if (arrMatches[ 2 ]){

                            // We found a quoted value. When we capture
                            // this value, unescape any double quotes.
                            strMatchedValue = arrMatches[ 2 ].replace(
                                new RegExp( "\"\"", "g" ),
                                "\""
                                );

                        } else {

                            // We found a non-quoted value.
                            strMatchedValue = arrMatches[ 3 ];

                        }


                        // Now that we have our value string, let's add
                        // it to the data array.
                        arrData[ arrData.length - 1 ].push( strMatchedValue );
                    }

                    // Return the parsed data.
                    return( arrData );
                }
            }
        })
        
        <?php
            echo $this->load->view("vue/vue-global-eventbus.js",null,true);
            echo $this->load->view("vue/vue-alert-dialog-component.js",null,true);
            echo $this->load->view("editor_common/global-site-header-component.js", null, true);
            echo $this->load->view("metadata_editor/vue-project-export-json-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-template-validation-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-field-validation-rules-util.js",null,true);
            echo $this->load->view("metadata_editor/vue-template-defaults-util.js",null,true);
            echo $this->load->view("metadata_editor/vue-template-apply-defaults-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-toast-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-login-component.js",null,true);
            echo $this->load->view("metadata_editor/fields/vue-field-date.js",null,true);
            echo $this->load->view("metadata_editor/vue-bounding-box-util.js",null,true);
            echo $this->load->view("metadata_editor/fields/vue-field-bounding-box.js",null,true);
            echo $this->load->view("metadata_editor/fields/vue-field-coordinate-pairs.js",null,true);

            echo $this->load->view("metadata_editor/vue-spreadmetadata-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-form-main-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-form-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-form-preview-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-bounding-box-preview-map-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-nested-section-preview-component.js",null,true);
            
            echo $this->load->view("metadata_editor/vue-files-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-resource-dctype-utils.js",null,true);
            echo $this->load->view("metadata_editor/vue-editor-project-modules-util.js",null,true);
            echo $this->load->view("metadata_editor/vue-external-resources-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-external-resources-edit-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-resumable-chunk-uploader.js",null,true);
            echo $this->load->view("metadata_editor/vue-nada-publish-uploader.js",null,true);
            echo $this->load->view("metadata_editor/vue-resumable-file-upload-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-external-resources-create-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-datafiles-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-datafile-edit-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-datafile-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-datafile-import-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-datafile-data-explorer-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-indicator-notes-util.js",null,true);
            echo $this->load->view("metadata_editor/vue-indicator-timeseries-data-explorer-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-data-explorer-host-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-dialog-datafile-export-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-dialog-batch-export-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-dialog-datafiles-sum-stats-options-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-microdata-resource-datafile-links-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-microdata-resource-details-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-external-resources-generate-microdata-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-dialog-batch-sum-stats-options-component.js",null,true);

            echo $this->load->view("metadata_editor/vue-variable-edit-documentation-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-variables-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-variables-validation-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-paged-frequencies-grid-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-variable-edit-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-variable-weights-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-paged-categories-grid-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-variable-missing-values-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-variable-categories-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-variable-info-edit-component.js",null,true);

            //tree view component
            echo $this->load->view("metadata_editor/vue-form-tree.js",null,true);

            //metadata grid component
            echo $this->load->view("metadata_editor/vue-grid-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-grid-preview-component.js",null,true);

            //nested
            echo $this->load->view("metadata_editor/vue-nested-section-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-global-field-enum-util.js",null,true);
            echo $this->load->view("metadata_editor/vue-dialog-enum-selection-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-global-registry-scalar-field-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-table-grid-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-form-input-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-nested-array-component.js",null,true);

            echo $this->load->view("metadata_editor/vue-simple-array-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-table-component.js",null,true);

            echo $this->load->view("metadata_editor/vue-geospatial-identification-component.js",null,true);

            echo $this->load->view("metadata_editor/vue-import-options-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-publish-options-component.js",null,true);
            echo $this->load->view("editor_common/vue-history-event-detail-dialog.js", null, true);
            echo $this->load->view("metadata_editor/vue-submit-for-publishing-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-publish-hub-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-sdmx-csv-export-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-project-package-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-external-resources-import-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-summary-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-summary-files-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-summary-sharing-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-thumbnail-component.js",null,true);

            echo $this->load->view("metadata_editor/vue-nested-section-subsection-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-repeated-field-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-form-section-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-generate-pdf-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-variable-groups-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-dialog-variable-selection-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-dialog-weight-variable-selection-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-dialog-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-dialog-datafile-replace-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-geospatial-feature-component.js",null,true);

            echo $this->load->view("metadata_editor/vue-page-preview-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-geospatial-gallery-component.js",null,true);

            //issues components
            echo $this->load->view("metadata_editor/vue-issue-apply-helper.js",null,true);
            echo $this->load->view("metadata_editor/vue-issue-status-badge-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-create-issue-dialog-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-issue-detail-dialog-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-field-issues-indicator-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-field-issues-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-issue-list-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-issue-create-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-issue-edit-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-project-issues-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-project-translation-languages-util.js",null,true);
            echo $this->load->view("metadata_editor/vue-project-translations-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-project-translation-edit-component.js",null,true);

            echo $this->load->view("project/vue-project-share-component.js", null, true);
            echo $this->load->view("project/vue-collection-share-component.js", null, true);
            echo $this->load->view("metadata_editor/vue-summary-collections-component.js", null, true);
            echo $this->load->view("metadata_editor/vue-project-tags-component.js", null, true);
            echo $this->load->view("metadata_editor/vue-textarea-latex-component.js", null, true);
            echo $this->load->view("metadata_editor/vue-project-history-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-admin-metadata-history-component.js",null,true);

            echo $this->load->view("metadata_editor/vue-metadata-type-edit-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-metadata-types-component.js",null,true);

            echo $this->load->view("metadata_editor/vue-schema-array-field-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-schema-object-field-component.js",null,true);

            echo $this->load->view("metadata_editor/vue-admin-metadata-edit-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-dialog-admin-metadata-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-summary-templates-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-json-edit-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-validation-report-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-import-report-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-geospatial-features-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-geospatial-feature-edit-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-geospatial-feature-import-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-geospatial-feature-characteristics-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-geospatial-feature-data-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-geospatial-feature-description-component.js",null,true);

            echo $this->load->view("metadata_editor/vue-indicator-dsd-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-global-codelist-codes-grid-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-indicator-dsd-global-codelist-preview-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-indicator-dsd-edit-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-indicator-dsd-import-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-indicator-dsd-chart-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-indicator-dsd-overview-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-indicator-notes-import-component.js",null,true);
            echo $this->load->view("metadata_editor/vue-indicator-data-page-component.js",null,true);
        ?>

        <?php if (empty($metadata)):?>
            var project_metadata={};
        <?php else:?>
            var project_metadata={}<?php //echo json_encode($metadata);?>;
        <?php endif;?>

        <?php if (empty($sid)):?>
            var project_sid=null;
        <?php else:?>
            var project_sid=<?php echo $sid;?>;
        <?php endif;?>


        let project_idno='<?php echo isset($idno) ? $idno : '';?>';
        let project_type='<?php echo isset($type) ? $type : '';?>';
        let user_has_edit_access=<?php echo $user_has_edit_access ? 'true' : 'false';?>;
        function editorTemplateHasItems(ft) {
            return !!(ft && ft.template && Array.isArray(ft.template.items));
        }

        // DSD features
        var dsd_temporary_features_enabled = true;

        //Define route components
        const main = {props:['element_id'],template: '<div><form-main/></div>' }
        const Home = { template: '<div><summary-component/> </div>' }
        const PublishProject = { template: '<div><publish-hub/></div>' }
        const CatalogPublications = { template: '<div><publish-hub/></div>' }
        const ProjectPackage = { template: '<div><project-package/> </div>' }
        const ProjectPdf = { template: '<div><generate-pdf/> </div>' }
        const ImportOptions = { template: '<div><import-options/> </div>' }
        const _main = {props: ['active_section'],template: '<div><study-metadata/></div>' }
        const Datafiles ={template: '<div><datafiles/></div>'}
        const Datafile = {props: ['file_id'],template: '<div><datafile/></div>' }
        const DatafileEdit=VueDatafileEdit;
        const DatafileExplorer = {props: ['file_id'],template: '<div><data-explorer-host :file_id="file_id" /></div>' }
        const DatafileImport = {template: '<div><datafile-import/></div>' }
        const Variables ={props: ['file_id'],template: '<div><variables/></div>'}
        const VariableGroups ={
            template: '<div><variable-groups ref="variableGroups" /></div>',
            beforeRouteLeave: function (to, from, next) {
                var child = this.$refs.variableGroups;
                if (child && typeof child.showUnsavedMessage === 'function' && !child.showUnsavedMessage()){
                    next(false);
                    return;
                }
                next();
            }
        }
        //const ResourcesComp ={props: ['index'],template: '<div><external-resources /></div>'}
        const ResourcesComp =VueExternalResources;
        const FileManager ={props: ['index'],template: '<div><file-manager /></div>'}
        const ResourcesImport ={template: '<div> <external-resources-import /></div>'}
        //const ResourcesEditComp ={props: ['index'],template: '<div><external-resources-edit /></div>'}
        const ResourcesEditComp =VueExternalResourcesEdit;
        const ResourcesCreateComp =VueExternalResourcesCreate;
        const ResourcesGenerateMicrodataComp = VueExternalResourcesGenerateMicrodata;
        const GeoFeatures ={props: ['index'],template: '<div><geospatial-features/></div>'}
        const GeoFeaturesImport ={props: ['index'],template: '<div><geospatial-feature-import/></div>'}
        const GeoFeature ={props: ['id'],template: '<div><geospatial-feature-edit :feature_id="id"/></div>'}
        const GeoFeatureCharacteristics ={props: ['feature_id'],template: '<div><geospatial-feature-characteristics :feature_id="feature_id"/></div>'}
        const GeoFeatureData ={props: ['feature_id'],template: '<div><geospatial-feature-data :feature_id="feature_id"/></div>'}
        const GeoFeatureDescription ={template: '<div><geospatial-feature-description/></div>'}
        const PagePreview ={template: '<div><page-preview/></div>'}
        const GeoGallery ={template: '<div><geospatial-gallery/></div>'}
        const IndicatorDsdImport ={template: '<div><indicator-dsd-import/></div>'}
        const IndicatorDsdChart ={template: '<div><indicator-dsd-chart/></div>'}
        const IndicatorDsdOverview ={template: '<div><indicator-dsd-overview/></div>'}
        const ProjectHistory ={template: '<div><project-history/></div>'}
        const AdminMetadataHistory ={template: '<div><admin-metadata-history/></div>'}
        const SdmxCsvExport = {template: '<div><sdmx-csv-export-options/></div>'}
        const ValidationReport ={template: '<div><validation-report/></div>'}
        const ImportReport ={template: '<div><import-report/></div>'}
        
        const AdminMetadataEdit= VueAdminMetadataEdit;
        //const MetadataTypeEditComp=VueMetadataTypeEdit;
        const MetadataTypesComp =VueMetadataTypes;

        function translationsRouteGuard(to, from, next) {
            if (typeof projectTranslationsUiEnabled === 'function' && projectTranslationsUiEnabled(project_type)) {
                next();
                return;
            }
            next('/');
        }

        //routes
        const routes = [
            { path: '/', component: Home },
            { path: '/page-preview', component: PagePreview },
            { path: '/publish', component: PublishProject, name: 'publish' },
            { path: '/publications', redirect: function (to) { return { path: '/publish', query: Object.assign({}, to.query, { tab: 'queue' }) }; } },
            { path: '/publish-ready', redirect: function (to) { return { path: '/publish', query: Object.assign({}, to.query, { tab: 'queue' }) }; } },
            { path: '/publish-request', redirect: function (to) { return { path: '/publish', query: Object.assign({}, to.query, { tab: 'queue' }) }; } },
            { path: '/project-package', component: ProjectPackage },
            { path: '/generate-pdf', component: ProjectPdf },            
            { path: '/import', component: ImportOptions },
            { path: '/study/:element_id', component: main, name: 'study',props: true },
            { path: '/datafile/:file_id', component: DatafileEdit, props:true, name: 'datafile-edit' },
            { path: '/data-explorer/:file_id', component: DatafileExplorer, props:true },
            { path: '/datafiles', component: Datafiles },
            { path: '/datafiles/import', component: DatafileImport },
            { path: '/variables/:file_id', component: Variables, props: true },
            { path: '/variables-validation/:file_id', component: { props: ['file_id'], template: '<div><variables-validation></variables-validation></div>' }, props: true, name: 'variables-validation' },
            { path: '/variable-groups', component: VariableGroups},
            { path: '/external-resources', component: ResourcesComp, props: true, name: 'external-resources'},
            { path: '/external-resources/create', component: ResourcesCreateComp, props: true, name: 'external-resources-create'},
            { path: '/external-resources/import', component: ResourcesImport},
            { path: '/external-resources/generate-microdata', component: ResourcesGenerateMicrodataComp, name: 'external-resources-generate-microdata'},
            { path: '/external-resources/regenerate/:resource_id', component: ResourcesGenerateMicrodataComp, props: true, name: 'external-resources-regenerate-microdata'},
            { path: '/external-resources/:index', component: ResourcesEditComp, props: true, name: 'external-resources-edit'},            
            { path: '/files', component: FileManager, props: true},
            { path: '/geospatial-features', component: GeoFeatures, props: true},
            { path: '/geospatial-features/description', component: GeoFeatureDescription, props: true},
            { path: '/geospatial-features/import', component: GeoFeaturesImport, props: true},
            { path: '/geospatial-features/edit/:id', component: GeoFeature, props: true },
            { path: '/geospatial-features/:feature_id/characteristics', component: GeoFeatureCharacteristics, props: true },
            { path: '/geospatial-features/:feature_id/data', component: GeoFeatureData, props: true },
            // This route must come last to avoid matching /description or /import
            { path: '/geospatial-features/:id', component: GeoFeature, props: true },
            { path: '/geospatial-gallery', component: GeoGallery, props: true },
            { path: '/indicator-dsd', redirect: '/indicator-dsd-overview' },
            { path: '/indicator-dsd-import', redirect: { path: '/data-explorer/INDICATOR_DATA', query: { tab: 'import' } } },
            { path: '/indicator-dsd-chart', component: IndicatorDsdChart, name: 'indicator-dsd-chart', props: true },
            { path: '/indicator-dsd-overview', component: IndicatorDsdOverview, name: 'indicator-dsd-overview', props: true },
            { path: '/translations', component: { template: '<project-translations/>' }, name: 'project-translations', beforeEnter: translationsRouteGuard },
            { path: '/translations/:language', component: { props: ['language'], template: '<project-translation-edit :language="language"/>' }, props: true, name: 'project-translation-edit', beforeEnter: translationsRouteGuard },
            { path: '/issues', component: { template: '<project-issues :project-id="$root.dataset_id" :can-edit="$root.UserHasEditAccess"/>' }, name: 'issues' },
            { path: '/issues/create', component: VueIssueCreate, name: 'issue-create' },
            { path: '/issues/:issueId', component: VueIssueEdit, props: true, name: 'issue-edit' },
            { path: '/change-log', component: ProjectHistory },
            { path: '/sdmx-csv-export', component: SdmxCsvExport },
            { path: '/validation-report', component: ValidationReport, name: 'validation-report', props: true },
            { path: '/import-report', component: ImportReport, name: 'import-report' },
            { path: '/metadata-types', component: MetadataTypesComp, name:'metadata-types', props: true },
            { path: '/metadata-types/:type_id/change-log', component: AdminMetadataHistory, name:'admin-metadata-change-log', props: true },
            //{ path: '/metadata-types/:type_id', component: MetadataTypeEditComp, name:'metadata-type', props: true }
            { path: '/metadata-types/:type_id', component: AdminMetadataEdit, name:'metadata-type', props: true }

        ]

        const router = new VueRouter({
            routes
        })


        router.beforeEach((to, from, next)=>{
            route_path=to.path.replace('/study/','');

            console.log("route path",route_path);

            // On refresh, template is not loaded yet — do not strip the hash route.
            if (!store.state.app_bootstrap_complete) {
                next();
                return;
            }

            if (!store.state.template_structure_valid && to.path !== '/' && to.path !== '/page-preview' && to.path !== '/import-report' && to.path !== '/publications' && to.path !== '/publish' && to.path !== '/publish-ready' && to.path !== '/publish-request') {
                next({ path: '/', replace: true });
                return;
            }

            if (store.state.project_type === 'geospatial' && typeof EditorProjectModulesUtil !== 'undefined') {
                var templateRoot = EditorProjectModulesUtil.getTemplateRootFromFormTemplate(store.state.formTemplate);
                if (to.path.startsWith('/geospatial-features') && templateRoot
                    && !EditorProjectModulesUtil.isModuleVisible(templateRoot, 'feature_catalogue')) {
                    next({ path: '/', replace: true });
                    return;
                }
                if (to.path.startsWith('/geospatial-gallery') && templateRoot
                    && !EditorProjectModulesUtil.isModuleVisible(templateRoot, 'geospatial_gallery')) {
                    next({ path: '/', replace: true });
                    return;
                }
            }

            if (to.path.startsWith('/study/')) {
                store.dispatch('syncActiveNodeFromRoute', to);
            }

            next();
        })

        var store = new Vuex.Store({
            state: {
                user_has_edit_access:user_has_edit_access,
                active_section: "not set",
                project_type:project_type,
                idno:project_idno, //project unique ID
                metadata_idno:'',//study idno
                project_id:project_sid,
                formData: project_metadata,
                formTemplate: {},
                formTemplateParts: {},
                templates:[],//list of templates available                
                treeActiveNode:null,
                treeItems:[],
                active_node: {
                    id: 'table_description.title_statement.table_number'
                },
                external_resources:[],
                metadata_types:[],//business/application/other metadata
                data_files:[],
                variable_groups:[],
                geospatial_features:[],
                variables:{
                    "F1":{}
                },
                // Category/frequency pages for the variable currently open. Filled by the single
                // detail request on click and cleared when another variable is opened, so nothing
                // is reused across variables or across edits by other users.
                variable_values:{
                    uid:null,
                    categories:null,
                    frequencies:null
                },
                project_isloading:false,
                project_is_locked:false,
                project_needs_data_upgrade:false,
                project_data_version:null,
                project_data_version_required:2,
                project_version_info:null,
                template_structure_valid: false,
                template_isloading: false,
                app_bootstrap_complete: false,
                variables_loaded:false,
                variables_isloading:false,
                variables_active_tab:"documentation",
                variable_documentation_fields:[
                    "variable.var_imputation",
                    "variable.var_derivation",
                    "variable.var_security",
                    "variable.var_respunit",
                    "variable.var_qstn_preqtxt",
                    "variable.var_qstn_qstnlit",
                    "variable.var_qstn_postqtxt",
                    "variable.var_forward",
                    "variable.var_backward",                    
                    "variable.var_qstn_ivulnstr",
                    "variable.var_universe",
                    "variable.var_txt",
                    "variable.var_codinstr",
                    "variable.var_concept",
                    "variable.var_notes",
                    "variable.var_std_catgry"
                ],
                variable_template_items_enabled:[
                    "variable.var_imputation",
                    "variable.var_derivation",
                    "variable.var_security",
                    "variable.var_respunit",
                    "variable.var_qstn_preqtxt",
                    "variable.var_qstn_qstnlit",
                    "variable.var_qstn_postqtxt",
                    "variable.var_forward",
                    "variable.var_backward",                    
                    "variable.var_qstn_ivulnstr",
                    "variable.var_universe",
                    "variable.var_txt",
                    "variable.var_codinstr",
                    "variable.var_concept",
                    "variable.var_notes",
                    "variable.var_std_catgry"
                ],                                    
                formTextFieldStyle:
                { 
                    clearable: true,
                    "single-line":true,
                    dense:true,
                    filled:false,
                    outlined:true,                    
                    style:"xborder-top:1px solid gray;"
                },
                openIssuesSummary: [],
                openFieldIssuesMenuFieldPath: null
            },
            getters: {
                getUserHasEditAccess(state){
                    return state.user_has_edit_access;
                },
                getProjectIsLocked(state){
                    return state.project_is_locked;
                },
                getProjectVersionInfo(state){
                    return state.project_version_info;
                },
                getIDNO(state){
                    return state.idno;
                },
                getProjectID(state){
                    return state.project_id;
                },
                getProjectType(state){
                    return state.project_type;
                },
                getMetadataTypes(state){//todo remove
                    return state.metadata_types;
                },
                getAdminMetadataTemplates(state){
                    return state.metadata_types;
                },
                getProjectTemplate(state){
                    return state.formTemplate;
                },
                getDataFiles(state) {
                    return state.data_files;
                },
                getDataFileById: (state) => (fid) => {
                    for(i=0;i<state.data_files.length;i++){
                        if(state.data_files[i].file_id==fid){
                            return state.data_files[i];
                        }
                    }
                },
                getDataFileNameById: (state) => (fid) => {
                    for(i=0;i<state.data_files.length;i++){
                        if(state.data_files[i].file_id==fid){
                            return state.data_files[i].file_name;
                        }
                    }
                },                
                getVariablesAll(state) {                
                    return state.variables;
                },
                getVariablesByFid: (state) => (fid) => {
                    return state.variables[fid];
                },
                getMaxFileId: function(state){
                    var max_file_id=0;
                    let datafiles=state.data_files;
                    
                    for(i=0;i<datafiles.length;i++){
                        file_id=datafiles[i].file_id;
                        if (parseInt(file_id.substr(1))>max_file_id){
                            max_file_id=file_id.substr(1);
                        }
                    }

                    return parseInt(max_file_id);
                },
                getMaxVariableId: function(state){
                    var max_var=0;
                    let variables=state.variables;
                    let datafile_names=Object.keys(variables);

                    for(k=0;k<datafile_names.length;k++){
                        fid=datafile_names[k];
                        if (!Array.isArray(variables[fid])) {
                            continue;
                        }
                        
                        for(i=0;i<variables[fid].length;i++){
                            variable=variables[fid][i];
                            if (!variable || !variable.vid || typeof variable.vid !== 'string') {
                                continue;
                            }
                            if(parseInt(variable.vid.substr(1))>max_var){
                                max_var=variable.vid.substr(1);
                            }
                        }
                    }
                    return parseInt(max_var);
                },
                getVariablesActiveTab: function(state){
                    return state.variables_active_tab;
                },
                getTreeItems(state){
                    return state.treeItems;
                },
                //find template item by key                
                getTemplateItemByKey: (state) => (key) => {
                    
                    let findTemplateByItemKey= function (items,key){
                        let item=null;
                        let found=false;
                        let i=0;

                        while(!found && i<items.length){
                            if (items[i].key==key){
                                item=items[i];
                                found=true;
                            }else{
                                if (items[i].items){
                                    item=findTemplateByItemKey(items[i].items,key);
                                    if (item){
                                        found=true;
                                    }
                                }
                                if (!found && items[i].props && Array.isArray(items[i].props)){
                                    item=findTemplateByItemKey(items[i].props,key);
                                    if (item){
                                        found=true;
                                    }
                                }
                            }
                            i++;                        
                        }
                        return item;
                    }

                    if (!editorTemplateHasItems(store.state.formTemplate)) {
                        return null;
                    }
                    let items=store.state.formTemplate.template.items;
                    let item=findTemplateByItemKey(items, key);

                    return item;
                },
                GetVariableDocumentationFields: function(state){                    
                    return state.variable_documentation_fields;
                },
                getOpenIssuesSummary: function(state) {
                    return state.openIssuesSummary || [];
                },
                getOpenIssueCountByFieldPath: function(state) {
                    return function(fieldPath) {
                        if (!fieldPath || !state.openIssuesSummary || !state.openIssuesSummary.length) return 0;
                        return state.openIssuesSummary.filter(function(i) { return i.field_path === fieldPath; }).length;
                    };
                },
                getOpenFieldIssuesMenuFieldPath: function(state) {
                    return state.openFieldIssuesMenuFieldPath;
                }
            },
            actions: {               
                syncActiveNodeFromRoute: function(context, route) {
                    if (!route || !route.path || route.path.indexOf('/study/') !== 0) {
                        return;
                    }
                    if (!store.state.template_structure_valid) {
                        return;
                    }
                    var nodeKey = route.params && route.params.element_id
                        ? route.params.element_id
                        : route.path.replace(/^\/study\/?/, '').split('/').filter(Boolean)[0];
                    if (!nodeKey) {
                        return;
                    }
                    var item = context.getters.getTemplateItemByKey(nodeKey);
                    if (item) {
                        context.commit('tree_active_node_path', nodeKey);
                    }
                },
                async initData({commit},options) {
                    store.state.project_isloading=true;
                    store.state.template_isloading=true;
                    try {
                        await store.dispatch('loadProjectTemplate', {
                            template_uid: (typeof project_template_uid !== 'undefined') ? project_template_uid : ''
                        });
                        await store.dispatch('loadTemplatesList',{});
                        await store.dispatch('loadProject',{dataset_id:options.dataset_id});
                        await store.dispatch('loadDataFiles',{dataset_id:options.dataset_id});
                        await store.dispatch('loadExternalResources',{dataset_id:options.dataset_id});
                        await store.dispatch('loadVariableGroups',{dataset_id:options.dataset_id});
                        await store.dispatch('loadMetadataTypesList',{});
                        await store.dispatch('fetchOpenIssuesSummary', { projectId: store.state.project_id });

                        // Load geospatial features for geospatial projects
                        if (store.state.project_type === 'geospatial') {
                            await store.dispatch('loadGeospatialFeatures',{dataset_id:options.dataset_id});
                        }

                        store.state.variables_loaded=true;
                    } finally {
                        store.state.template_isloading=false;
                        store.state.project_isloading=false;
                    }
                },
                async initTreeItems({commit},options) {               
                    if (editorTemplateHasItems(store.state.formTemplate)) {
                        store.state.treeItems=store.state.formTemplate.template.items;
                    } else {
                        store.state.treeItems=[];
                    }
                },
                async loadTemplatesList({commit},options) {
                    let url=CI.base_url + '/api/templates/list/'+store.state.project_type;
                    return axios
                    .get(url)
                    .then(function (response) {
                        store.state.templates=response.data.result;
                    })
                    .catch(function (error) {
                        console.log(error);
                    });
                },
                async loadProjectTemplate({dispatch}, options) {
                    return dispatch('loadTemplateByUID', {
                        template_uid: options.template_uid || ''
                    });
                },
                async loadTemplateByUID({commit},options) {
                    const template_uid = options.template_uid || '';
                    if (!template_uid) {
                        store.state.formTemplate = {};
                        store.state.template_structure_valid = false;
                        return false;
                    }

                    const url = CI.base_url + '/api/templates/' + template_uid;
                    try {
                        const response = await axios.get(url);
                        if (response.data && response.data.template) {
                            store.state.formTemplate = response.data;
                            store.state.template_structure_valid = editorTemplateHasItems(response.data);
                            return true;
                        }

                        store.state.formTemplate = {};
                        store.state.template_structure_valid = false;
                        console.log("error load template", response.data);
                        alert("error loading template");
                        return false;
                    } catch (error) {
                        store.state.formTemplate = {};
                        store.state.template_structure_valid = false;
                        console.log(error);
                        throw error;
                    }
                },
                fetchOpenIssuesSummary: function({ commit, state }, options) {
                    var projectId = (options && options.projectId) || state.project_id;
                    if (!projectId) return Promise.resolve();
                    var url = CI.base_url + '/api/issues/project/' + projectId + '/summary';
                    return axios.get(url, { params: { limit: 500 } })
                        .then(function(response) {
                            if (response.data && response.data.status === 'success' && response.data.issues) {
                                commit('setOpenIssuesSummary', response.data.issues);
                            }
                        })
                        .catch(function(err) {
                            console.warn('fetchOpenIssuesSummary failed', err);
                        });
                },
                openFieldIssuesMenu: function({ commit }, fieldPath) {
                    commit('setOpenFieldIssuesMenuFieldPath', fieldPath);
                },
                async loadProject({commit},options) {
                    let url=CI.base_url + '/api/editor/'+options.dataset_id;
                    return axios
                    .get(url)
                    .then(function (response) {                        
                        if (response.data.project && response.data.project.metadata){
                            if (response.data.project.metadata.constructor.name == 'Object'){
                                store.state.formData=response.data.project.metadata;
                                if (response.data.project.study_idno){
                                    store.state.metadata_idno=response.data.project.study_idno;
                                }
                                
                                store.state.project_is_locked = parseInt(response.data.project.is_locked, 10) === 1;

                                var p = response.data.project;
                                store.state.project_needs_data_upgrade = !!p.project_needs_data_upgrade;
                                store.state.project_data_version = (p.data_version === null || p.data_version === undefined)
                                    ? null
                                    : parseInt(p.data_version, 10);
                                store.state.project_data_version_required = parseInt(p.project_data_version_required, 10) || 2;

                                store.state.project_version_info={
                                    version_number:response.data.project.version_number,
                                    version_created:response.data.project.version_created,
                                    version_notes:response.data.project.version_notes,
                                    version_created_by:response.data.project.version_created_by
                                }
                                
                            }else{
                                alert("Error reading project metadata");
                                console.log("Error reading project metadata",response.data);
                                store.state.formData={};
                            }
                        }                        
                    })
                    .catch(function (error) {
                        console.log("error loading project",error);
                    });
                },
                async loadDataFiles({commit},options) {                    
                    let url=CI.base_url + '/api/datafiles/'+options.dataset_id;
                    return axios
                    .get(url)
                    .then(function (response) {
                        let data_files_=[];
                        if(response.data.datafiles){
                            Object.keys(response.data.datafiles).forEach(function(element, index) { 
                                data_files_.push(response.data.datafiles[element]);
                            })
                            commit('data_files',data_files_);
                        }
                    })
                    .catch(function (error) {
                        console.log("error loading datafiles", error);
                    });                    
                },
                async loadGeospatialFeatures({commit},options) {                    
                    let url=CI.base_url + '/api/geospatial-features/'+options.dataset_id;
                    return axios
                    .get(url)
                    .then(function (response) {
                        if(response.data.status === 'success'){
                            commit('setGeospatialFeatures',response.data.features);
                        }
                    })
                    .catch(function (error) {
                        console.log("error loading geospatial features", error);
                    });                    
                },
                async loadAllVariables({commit,state},options) {                    
                    i=0;
                    for (let file of state.data_files) {
                        await store.dispatch('loadVariables',{dataset_id:options.dataset_id, fid:file.file_id});
                    }
                },
                async loadVariables({commit, state}, options) {//options {dataset_idno,fid,q}
                    const compact = true;
                    const BATCH_SIZE = compact ? 200 : 500;
                    let offset = 0;
                    let allVariables = [];
                    let total = null;
                    const q = options.q ? String(options.q) : '';
                    
                    do {
                        let url = CI.base_url + '/api/variables/' + options.dataset_id + '/' + options.fid + '?offset=' + offset + '&limit=' + BATCH_SIZE;
                        if (!compact) {
                            url += '&detailed=1';
                        }
                        if (q) {
                            url += '&q=' + encodeURIComponent(q);
                        }
                        
                        try {
                            let response = await axios.get(url);
                            
                            if(response.data.variables && response.data.variables.length > 0){
                                // Accumulate variables from this batch
                                allVariables = allVariables.concat(response.data.variables);
                                
                                // Get total count from first response
                                if(total === null && response.data.total !== undefined){
                                    total = response.data.total;
                                }
                                
                                // Update offset for next batch
                                offset += response.data.variables.length;
                                
                                // Continue if we got a full batch (might be more)
                                if(response.data.variables.length < BATCH_SIZE){
                                    // Last batch or no more data
                                    break;
                                }
                            } else {
                                // No more variables
                                break;
                            }
                        } catch (error) {
                            console.log("error loading variables batch", error);
                            throw error;
                        }
                    } while(total === null || offset < total);

                    // Always commit (including []): otherwise an empty file or a full
                    // delete leaves a stale list for the group picker / weight dialog /
                    // validation (review P1-8).
                    commit('variables',{
                        'variables':allVariables,
                        'fid':options.fid
                    });
                    
                    return allVariables;
                },
                async loadExternalResources({commit}, options) {
                    let url=CI.base_url + '/api/resources/'+options.dataset_id;
                    return axios
                    .get(url)
                    .then(function (response) {
                        if(response.data.resources){
                            commit('external_resources',response.data.resources);
                        }
                    })
                    .catch(function (error) {
                        console.log("external resource loading error",error);
                    });
                },
                async loadAdminMetadataTemplates({commit}, options){
                    store.dispatch('loadMetadataTypesList');
                },
                async loadMetadataTypesList({commit},options) {
                    let url=CI.base_url + '/api/admin-metadata/templates_by_project/'+store.state.project_id;
                    return axios
                    .get(url)
                    .then(function (response) {
                        commit('setMetadataTypes', response.data.result);
                    })
                    .catch(function (error) {
                        console.log('loadMetadataTypesList error:', error);
                    });
                },
                async loadVariableGroups({commit},options) {
                    let url=CI.base_url + '/api/variable_groups/'+options.dataset_id + "?variable_groups";
                    return axios
                    .get(url)
                    .then(function (response) {                        
                        if(response.data.variable_groups){                            
                            //#commit('variable_groups',response.data.variable_groups);
                            store.state.variable_groups=response.data.variable_groups;
                        }
                    })
                    .catch(function (error) {
                        console.log("error loading variable groups", error);
                    });                    
                },
                async importDataFileSummaryStatisticsQueue({commit,getters}, options)
                {
                    let url=CI.base_url + '/api/data/generate_summary_stats_queue/'+getters.getProjectID + '/' + options.file_id;                    
                    let resp = await axios.get(url);
                    return resp;
                },
                async importDataFileSummaryStatisticsQueueStatusCheck({commit,getters}, options)
                {
                    let url=CI.base_url + '/api/data/summary_stats_queue_status/'+getters.getProjectID + '/' + options.file_id + '/' +  options.job_id;
                    let resp = await axios.get(url);
                    return resp;
                },                 
                async generateCsvQueue({commit,getters}, options)
                {
                    let url=CI.base_url + '/api/data/generate_csv_queue/'+getters.getProjectID + '/' + options.file_id;
                    let resp = await axios.get(url);
                    return resp;                
                },
                async generateCsvQueueStatusCheck({commit,getters}, options)
                {
                    let url=CI.base_url + '/api/data/generate_csv_job_status/'+getters.getProjectID + '/' + options.file_id + '/' +  options.job_id;
                    let resp = await axios.get(url);
                    return resp;                
                },
                async validateExport({commit,getters}, options)
                {
                    let url=CI.base_url + '/api/data/validate_export/'+getters.getProjectID + '/' + options.file_id;
                    let params = {
                        "format": options.format,
                        "show_all_errors": options.show_all_errors || false
                    }

                    let resp = await axios.get(url, {params: params});
                    return resp;                
                },
                async exportDatafileQueue({commit,getters}, options)
                {
                    let url=CI.base_url + '/api/data/export_datafile_queue/'+getters.getProjectID + '/' + options.file_id;
                    let formData = {
                        "format": options.format
                    };
                    if (options.export_options != null && typeof options.export_options === 'object') {
                        formData.export_options = options.export_options;
                    }

                    let resp = await axios.post(url,formData);
                    return resp;                
                },
                async getJobStatus({commit,getters}, options)
                {
                    let url=CI.base_url + '/api/data/job_status/'+ options.job_id;
                    let resp = await axios.get(url);
                    return resp;                
                },
                async cleanUpData({commit,getters}, options)
                {
                    let url=CI.base_url + '/api/datafiles/cleanup/'+getters.getProjectID;
                    let resp = await axios.post(url);
                    return resp;                
                },
                async createBatchExportZip({commit,getters}, options)
                {
                    let url=CI.base_url + '/api/datafiles/batch_export_zip/'+getters.getProjectID;
                    let body = { filenames: options.filenames || [] };
                    if (options.zip_filename) body.zip_filename = options.zip_filename;
                    if (options.stata_version != null) body.stata_version = options.stata_version;
                    let resp = await axios.post(url, body);
                    return resp;
                },
            },
            mutations: VueDeepSet.extendMutation({
                // other mutations
                data_model (state,data) {
                    console.log("value added");
                },
                tree_active_node(state,node){//tobe removed
                    alert("toberemoved");
                    //state.treeActiveNode=state.formTemplateParts[node];
                },
                tree_active_node_path(state,node_key){
                    state.treeActiveNode=store.getters.getTemplateItemByKey(node_key);
                },
                tree_active_node_data(state,node){
                    console.log("active node",node);
                    state.treeActiveNode=node;
                },

                external_resources(state,data){
                    state.external_resources=data;
                },
                external_resources_add(state,newResource){
                    let new_idx=state.external_resources.push(newResource)-1;
                    return new_idx;//index of newly added resource
                },
                data_files(state,data){
                    state.data_files=data;                    
                },
                data_files_add(state,newFile){
                    let new_idx=state.data_files.push(newFile)-1;
                    return new_idx;
                },
                setGeospatialFeatures(state,data){
                    state.geospatial_features=data;                    
                },
                setMetadataTypes(state,data){
                    state.metadata_types=data;
                },
                variables(state,data){
                    Vue.set(state.variables, data.fid, data.variables);
                },
                variable_add(state,data){
                    if (!data || !data.fid || !data.variable) {
                        return;
                    }
                    if (!Array.isArray(state.variables[data.fid])){
                        Vue.set(state.variables, data.fid, []);
                    }
                    state.variables[data.fid].push(data.variable);
                },
                variable_replace(state,data){
                    var list = state.variables[data.fid];
                    if (!list || !data.variable) {
                        return;
                    }
                    for (var i = 0; i < list.length; i++) {
                        if (list[i] && Number(list[i].uid) === Number(data.uid)) {
                            Vue.set(list, i, data.variable);
                            return;
                        }
                    }
                },
                // Patch fields on a compact Vuex row (e.g. rename) without a full reload.
                variable_patch(state,data){
                    var list = state.variables[data.fid];
                    if (!Array.isArray(list) || !data || data.uid == null) {
                        return;
                    }
                    for (var i = 0; i < list.length; i++) {
                        if (list[i] && Number(list[i].uid) === Number(data.uid)) {
                            Vue.set(list, i, Object.assign({}, list[i], data.patch || {}));
                            return;
                        }
                    }
                },
                variable_remove(state,data){
                    if (!Array.isArray(state.variables[data.fid])){
                        return;
                    }
                    if (data.uid != null) {
                        var list = state.variables[data.fid];
                        for (var i = list.length - 1; i >= 0; i--) {
                            if (list[i] && Number(list[i].uid) === Number(data.uid)) {
                                list.splice(i, 1);
                            }
                        }
                        return;
                    }
                    if (data.idx !== undefined && data.idx !== null) {
                        state.variables[data.fid].splice(data.idx, 1);
                    }
                },
                // Drop the cached list so the next groups/weight open reloads it (P1-8).
                variables_invalidate(state, fid){
                    if (fid) {
                        Vue.delete(state.variables, fid);
                        return;
                    }
                    state.variables = {};
                },
                variable_values_set(state,data){
                    Vue.set(state,'variable_values',{
                        uid: data && data.uid ? Number(data.uid) : null,
                        categories: data && data.categories ? data.categories : null,
                        frequencies: data && data.frequencies ? data.frequencies : null
                    });
                },
                variable_values_clear(state){
                    Vue.set(state,'variable_values',{uid:null,categories:null,frequencies:null});
                },
                variables_active_tab(state,data){
                    state.variables_active_tab=data;
                },
                setOpenIssuesSummary(state, issues) {
                    state.openIssuesSummary = issues || [];
                },
                setOpenFieldIssuesMenuFieldPath(state, fieldPath) {
                    state.openFieldIssuesMenuFieldPath = fieldPath;
                }
            })            
        })


        const isUniqueIDNO = (value) => {
                let sid='<?php echo $sid;?>';
                let url='<?php echo site_url('/api/datasets/check_idno/');?>' + value + '/' + sid;
                
                return axios.get(url)
                .then(function (response) {                    
                    if (response.status==200 && response.data.id==sid){
                        return {
                            valid: true,
                            data:{
                                message: 'IDNO is valid'
                            }
                        }
                    }

                    return {
                        valid: response.status==404,
                        data:{
                            message: 'IDNO exists'
                        }
                    }
                })
                .catch(function (error) {                        
                    console.log(error);                      
                    return {
                        valid: error.response.status==404,//valid if statuscode==404
                        data:{
                            message: 'IDNO not found'
                        }
                    }
                });        
        };

  
        VeeValidate.extend('idno', {
            validate: isUniqueIDNO,
            getMessage: (field, params, data) => {
                return data.message;
            },
            message: 'Please enter a unique value.'
        });

        VeeValidate.extend('is_uri', {
            validate(value){
                
                try { 
                    return Boolean(new URL(value)); 
                }
                catch(e){ 
                    return false; 
                }
            },
            getMessage: (field, params, data) => {
                return data.message;
            },
            message: 'Value must be a URL e.g. http://example.com'
        });

        function isEmptyValidationValue(value) {
            return value === null || value === undefined || value === '';
        }

        VeeValidate.extend('iso_date', {
            validate(value) {
                if (isEmptyValidationValue(value)) {
                    return true;
                }
                if (typeof FieldValidationRulesUtil !== 'undefined') {
                    return FieldValidationRulesUtil.isIsoDate(String(value));
                }
                return true;
            },
            message: 'The {_field_} field must be a date in YYYY-MM-DD format.'
        });

        VeeValidate.extend('iso_date_partial', {
            validate(value) {
                if (isEmptyValidationValue(value)) {
                    return true;
                }
                if (typeof FieldValidationRulesUtil !== 'undefined') {
                    return FieldValidationRulesUtil.isIsoDatePartial(String(value));
                }
                return true;
            },
            message: 'The {_field_} field must be a date in YYYY, YYYY-MM, or YYYY-MM-DD format.'
        });

        VeeValidate.extend('iso_year', {
            validate(value) {
                if (isEmptyValidationValue(value)) {
                    return true;
                }
                if (typeof FieldValidationRulesUtil !== 'undefined') {
                    return FieldValidationRulesUtil.isIsoYear(String(value));
                }
                return true;
            },
            message: 'The {_field_} field must be a year in YYYY format.'
        });

        VeeValidate.extend('iso_year_month', {
            validate(value) {
                if (isEmptyValidationValue(value)) {
                    return true;
                }
                if (typeof FieldValidationRulesUtil !== 'undefined') {
                    return FieldValidationRulesUtil.isIsoYearMonth(String(value));
                }
                return true;
            },
            message: 'The {_field_} field must be a year and month in YYYY-MM format.'
        });

        VeeValidate.extend('iso_datetime', {
            validate(value) {
                if (isEmptyValidationValue(value)) {
                    return true;
                }
                if (typeof FieldValidationRulesUtil !== 'undefined') {
                    return FieldValidationRulesUtil.isIsoDateTime(String(value));
                }
                return true;
            },
            message: 'The {_field_} field must be a date and time in ISO 8601 format.'
        });

        //ignore validation if a required field is empty ('',null or undefined)
        VeeValidate.extend('required', {
            validate (value) {
                return {
                    required: true,
                    valid: ['', null, undefined].indexOf(value) === -1
                };        
            },
            computesRequired: true
            //message: 'This is a required field'
        });

        // Data type validation: checks for type mismatch (e.g., array/object where string expected)
        VeeValidate.extend('data_type', {
            params: ['fieldType'],
            validate(value, params) {
                let fieldType = params;
                if (Array.isArray(params)) {
                    fieldType = params[0];
                } else if (params && typeof params === 'object') {
                    fieldType = params.fieldType;
                }

                // Skip data_type validation for dropdown fields - they have their own validation through enum selection
                // and the v-model may be an enum object for display purposes
                if (fieldType === 'dropdown' || fieldType === 'dropdown-custom') {
                    return true;
                }
                
                // Map field types to expected types
                const typeMap = {
                    'text': 'string',
                    'string': 'string',
                    'textarea': 'string',
                    'number': 'number',
                    'integer': 'number',
                    'array': 'array'
                };
                
                const expectedType = typeMap[fieldType];
                
                // Skip validation for unsupported types
                if (!expectedType) {
                    return true;
                }
                
                // Skip if empty - let 'required' rule handle empty values
                if (value === null || value === undefined || value === '' || 
                    (Array.isArray(value) && value.length === 0)) {
                    return true;
                }
                
                // Determine actual type of the value
                const actualType = Array.isArray(value) ? 'array' : 
                                 (typeof value === 'object' && value !== null) ? 'object' : 
                                 typeof value;
                
                let isValid = false;
                let typeMismatch = false;
                
                if (expectedType === 'array') {
                    // For array type, value must be an array
                    isValid = Array.isArray(value);
                    typeMismatch = !isValid && (actualType === 'object' || actualType === 'string');
                } else if (expectedType === 'string') {
                    // For string type, value must be a string (not array or object)
                    isValid = actualType === 'string';
                    typeMismatch = !isValid && (actualType === 'array' || actualType === 'object');
                } else if (expectedType === 'number') {
                    // For number type, value must be a number
                    isValid = actualType === 'number';
                    typeMismatch = !isValid;
                }
                
                if (typeMismatch) {
                    // Construct error message with expected and actual types
                    const errorMessage = `Expected ${expectedType}, found ${actualType}. To fix, delete the field value and then type/select a new value.`;
                    
                    // Return error message via params
                    return {
                        valid: false,
                        data: {
                            message: errorMessage
                        }
                    };
                }
                
                return isValid;
            },
            getMessage: (field, params, data) => {
                // data.message contains the error message from validate function
                return data && data.message ? data.message : 'Invalid value. To fix, delete the field value and then type/select a new value';
            },
            message: 'Invalid value. To fix, delete the field value and then type/select a new value'
        });

    Vue.component('ValidationProvider', VeeValidate.ValidationProvider);
    Vue.component('ValidationObserver', VeeValidate.ValidationObserver);

    const { Splitpanes, Pane } = splitpanes;


    Vue.component("pane", Pane);
    Vue.component("splitpanes", Splitpanes);
    //Vue.component("draggable", draggable);
</script>