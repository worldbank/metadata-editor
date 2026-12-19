<html>

<head>
  <link rel="icon" href="<?php echo base_url();?>favicon.ico">
  <link href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/mdi.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.13.0/css/all.min.css" crossorigin="anonymous" />

  <link href="<?php echo base_url();?>vue-app/assets/vuetify.min.css" rel="stylesheet">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, minimal-ui">

  <script src="<?php echo base_url();?>vue-app/assets/vue.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vuetify.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vuex.min.js"></script>
  
  <script src="<?php echo base_url(); ?>vue-app/assets/axios.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vue-i18n.js"></script>

  <script src="<?php echo base_url(); ?>vue-app/assets/sortable.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vuedraggable.umd.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/lodash.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/moment-with-locales.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vue-json-pretty.min.js"></script>
  <link href="<?php echo base_url();?>vue-app/assets/vue-json-pretty.min.css" rel="stylesheet">

  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@3.2/dist/css/adminlte.min.css">
  <link href="<?php echo base_url();?>vue-app/assets/styles.css?v=<?php echo @filemtime(FCPATH.'vue-app/assets/styles.css');?>" rel="stylesheet">

  <style>
    .tree-item-label {
      display: block
    }

    .v-treeview-node__root:hover {
      background: gainsboro;
      cursor: pointer;
    }

    .table-sm td,
    .table-sm th {
      font-size: small;
    }

    .iscut {
      color: #e56767;
    }

    .disabled-button-color {
      color: rgb(0 0 0 / 12%) !important;
    }

    .isactive {
      color: #fb8c00;
      background: #fb8c0021
    }

    .text-crop {
      max-width: 40em;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .additional-item {
      color: #6f42c1!important;
    }

    .v-icon.additional-item {
      color: #6f42c1!important;
    }

    .font-small{
      font-size:small;
    }

    .global-codelist-picker-card {
      max-height: 85vh;
      overflow: hidden;
    }
    .global-codelist-picker-dialog.v-dialog {
      overflow: hidden;
    }
    .global-codelist-picker-dialog .global-codelist-picker-card {
      display: flex;
      flex-direction: column;
    }
    .global-codelist-picker-body {
      flex: 1 1 auto;
      min-height: 0;
      overflow: hidden;
    }
    .global-codelist-picker-search {
      padding: 16px 20px 12px;
      flex-shrink: 0;
    }
    .global-codelist-picker-search .v-input {
      margin-top: 0 !important;
      margin-bottom: 0 !important;
    }
    .global-codelist-picker-content {
      padding-top: 0;
      min-height: 0;
    }
    .global-codelist-picker-table-wrap {
      flex: 1 1 auto;
      min-height: 0;
      max-height: none;
      overflow: auto;
    }
    .global-codelist-picker-table-wrap .global-codelist-picker-table.v-data-table {
      box-shadow: none !important;
    }
    .global-codelist-picker-table tbody tr {
      cursor: pointer;
    }
    .global-codelist-picker-row--selected {
      background: #e8f4ea !important;
    }
    .global-codelist-picker-actions {
      gap: 8px;
    }
    .global-codelist-picker-pending-label {
      max-width: 42%;
      min-width: 0;
    }
    .global-codelist-picker-dialog .global-codelist-picker-actions {
      background: #fff;
    }
    .global-codelist-picker-dialog .global-codelist-picker-cancel-btn {
      color: rgba(0, 0, 0, 0.87) !important;
    }
    .global-codelist-picker-dialog .global-codelist-picker-confirm-btn.theme--light.v-btn {
      background-color: #1976d2 !important;
      color: #fff !important;
    }
    .global-codelist-picker-dialog .global-codelist-picker-confirm-btn.theme--light.v-btn.v-btn--disabled {
      background-color: rgba(0, 0, 0, 0.12) !important;
      color: rgba(0, 0, 0, 0.38) !important;
    }
    .template-cv-switch-global-dialog .template-cv-switch-global-cancel-btn {
      color: rgba(0, 0, 0, 0.87) !important;
    }
    .template-cv-switch-global-dialog .template-cv-switch-global-confirm-btn.theme--light.v-btn {
      background-color: #1976d2 !important;
      color: #fff !important;
    }
    .global-codelist-codes-grid-search {
      padding: 0 2px;
    }
    .global-codelist-codes-grid {
      padding: 12px 14px;
    }
    .global-codelist-codes-grid-table-wrap {
      overflow: visible;
    }
    .global-codelist-codes-grid-table-wrap .global-codelist-codes-grid-table.v-data-table {
      box-shadow: none !important;
    }
    .global-codelist-codes-grid-title-link {
      color: #1976d2;
      text-decoration: none;
    }
    .global-codelist-codes-grid-title-link:hover {
      text-decoration: underline;
    }

    .template-controlled-vocabulary-panel {
      padding: 16px 18px;
      background: #fff;
      border: 1px solid rgba(0, 0, 0, 0.12);
      border-radius: 4px;
    }
    .template-controlled-vocabulary-panel .template-controlled-vocabulary {
      padding: 0;
    }
    .template-controlled-vocabulary-panel .global-codelist-link-summary {
      margin-bottom: 0;
    }
    .global-codelist-link-summary-actions .v-btn {
      min-width: 0;
    }
    .global-codelist-link-summary-text {
      min-width: 0;
    }
    .template-controlled-vocabulary-panel .global-codelist-codes-grid,
    .template-controlled-vocabulary-panel .global-codelist-link-field-codes {
      border: 1px solid rgba(0, 0, 0, 0.08);
      border-radius: 4px;
      padding: 12px 14px;
    }
    .template-controlled-vocabulary-panel .template-cv-inline-grid {
      margin: 8px 0 0;
    }
    .template-controlled-vocabulary-panel .template-cv-schema-hints {
      padding-top: 4px;
    }
    .template-controlled-vocabulary .v-input {
      max-width: 100%;
    }
    .template-cv-field-label {
      font-weight: 500;
      color: rgba(0, 0, 0, 0.87);
      font-size: small;
    }
    .template-cv-type-select.v-text-field,
    .template-cv-store-select.v-text-field {
      font-size: small;
    }
    .template-cv-type-select .v-select__selection,
    .template-cv-store-select .v-select__selection {
      font-size: small;
    }
    .template-cv-source-state-hint,
    .template-cv-source-hint {
      font-size: small;
      line-height: 1.4;
    }
    .template-cv-top-row {
      font-size: small;
    }
    .template-cv-type-col,
    .template-cv-store-col {
      padding-top: 2px;
    }
    @media (min-width: 960px) {
      .template-cv-type-col,
      .template-cv-store-col {
        padding-top: 4px;
      }
    }
    
    .search-field {
      font-size: 0.875rem;
    }
    
    .search-field .v-input__control {
      min-height: 32px !important;
    }
    
    .prop-item {
      color: #6c757d;
      font-style: italic;
    }
    
    /* Form label styling */
    label.mb-1.d-block {
      font-weight: 500;
      color: rgba(0, 0, 0, 0.87);
      margin-bottom: 4px !important;
    }
    
    .v-application .v-container--fluid {
      max-width: 100% !important;
      padding-left: 0 !important;
      padding-right: 0 !important;
      width: 100% !important;
    }
    
    .v-application {
      width: 100% !important;
      max-width: 100% !important;
    }
    
    body, html {
      width: 100% !important;
      max-width: 100% !important;
      overflow-x: hidden;
    }
    
    #app {
      width: 100% !important;
      max-width: 100% !important;
    }

    .v-text-field__details{
      display:none !important;
    }

    /* the page fills the screen below the site header; only the tree and the form scroll */
    .tm-page {
      display: flex;
      flex-direction: column;
      height: calc(100vh - 52px);
      overflow: hidden;
    }
    .tm-page > .tm-header,
    .tm-page > .tm-readonly { flex: none; }
    .tm-columns {
      flex: 1 1 auto;
      min-height: 0;
      display: flex;
    }
    .tm-column { height: 100%; }
    .tm-tree-col { flex: none; }
    .tm-props-col {
      flex: 1 1 auto;
      min-width: 0;
    }
    .tm-resizer {
      flex: none;
      width: 6px;
      margin: 0 -3px;
      position: relative;
      z-index: 6;
      cursor: col-resize;
    }
    .tm-resizer:hover,
    .tm-resizer:focus-visible,
    body.tm-resizing .tm-resizer {
      background: #c5cef0;
      outline: none;
    }
    body.tm-resizing {
      cursor: col-resize;
      user-select: none;
    }
    /* right sidebar: available items */
    .tm-side {
      flex: none;
      width: 330px;
      height: 100%;
      display: flex;
      flex-direction: column;
      border-left: 1px solid #e2e6f0;
      background: #fff;
    }
    .tm-side-head {
      flex: none;
      display: flex;
      align-items: center;
      height: 42px;
      padding: 0 14px;
      border-bottom: 1px solid #e2e6f0;
      font-size: 13px;
      font-weight: 600;
      color: #2f45a0;
    }
    .tm-side-body {
      flex: 1 1 auto;
      min-height: 0;
      overflow: auto;
    }
    .tm-side-empty {
      padding: 16px 14px;
      font-size: 13px;
      color: #8a91a8;
    }
    #app .tm-side .v-treeview-node__label { font-size: 13px; }
    #app .tm-side .v-treeview--dense .v-treeview-node__root { min-height: 30px; }
    #app .tm-side .v-treeview-node__level { width: 16px; border: 0; }
    #app .tm-side .v-treeview-node__children .v-treeview-node__children .v-treeview-node__content { margin-left: 0; }
    #app .tm-side .v-input--switch .v-label { font-size: 13px; font-weight: 500; }
    #app .tm-side .v-treeview-node__root { border-radius: 7px; margin: 0 6px; padding: 0 4px; }
    #app .tm-side .v-treeview-node__root::before { display: none; }
    #app .tm-side .v-treeview-node__root:hover { background: #f2f4fa; }
    #app .tm-side .v-treeview-node__root.v-treeview-node--active { background: #eef1fb; color: #2f45a0 !important; }
    #app .tm-side .v-treeview-node__prepend .v-icon.v-icon { font-size: 16px; }
    #app .tm-side .v-treeview-node__prepend .v-icon.v-icon:not(.primary--text) { color: #8a91a8; }
    #app .tm-side .tm-field-detail strong { font-weight: 600; }
    #app .tm-side .tm-field-detail .v-data-table { background: transparent; }
    #app .tm-side .tm-field-detail .v-data-table td,
    #app .tm-side .tm-field-detail .v-data-table th {
      height: auto;
      padding: 5px 6px;
      font-size: 12px;
      vertical-align: top;
      word-break: break-word;
    }
    #app .tm-side .tm-field-detail {
      margin: 8px 12px 16px;
      padding: 10px 12px;
      border: 1px solid #e2e6f0;
      border-radius: 9px;
      font-size: 12.5px;
    }
    .tm-column-scroll {
      height: 100%;
      overflow: auto;
    }

    /* header, read-only notice and tree toolbar (same look as the project editor header) */
    .tm-header {
      display: flex;
      align-items: center;
      gap: 12px;
      min-height: 72px;
      padding: 8px 20px;
      background: #fff;
      border-bottom: 1px solid #e3e6ef;
      z-index: 20;
    }
    .tm-type-icon {
      flex: none;
      display: inline-grid;
      place-items: center;
      width: 38px;
      height: 38px;
      border-radius: 9px;
      background: #eef1fb;
    }
    .tm-type-icon img {
      width: 22px;
      height: 22px;
      object-fit: contain;
    }
    #app .tm-type-icon .v-icon {
      font-size: 22px;
      color: #526bc7;
    }
    .tm-header-text {
      flex: 1 1 auto;
      min-width: 0;
    }
    .tm-title {
      margin: 0;
      overflow: hidden;
      font-size: 19px;
      font-weight: 600;
      line-height: 1.3;
      text-overflow: ellipsis;
      white-space: nowrap;
      color: #1b2440;
    }
    .tm-meta {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-top: 2px;
      overflow: hidden;
      font-size: 12.5px;
      white-space: nowrap;
      color: #8a91a6;
    }
    .tm-badge {
      display: inline-flex;
      align-items: center;
      gap: 3px;
      height: 20px;
      padding: 0 7px;
      border-radius: 5px;
      background: #eef0f5;
      font-size: 11.5px;
      font-weight: 600;
      color: #4a5068;
    }
    .tm-badge.is-custom {
      background: #eef1fb;
      color: #2f45a0;
    }
    .tm-badge.is-generated {
      background: #f3edfb;
      color: #6a3fa0;
    }
    #app .tm-badge .v-icon {
      color: inherit;
    }
    .tm-lang {
      display: inline-flex;
      align-items: center;
      height: 20px;
      padding: 0 6px;
      border: 1px solid #d5d9e5;
      border-radius: 5px;
      font-size: 11px;
      font-weight: 600;
      text-transform: uppercase;
      color: #5c6378;
    }
    .tm-uid {
      overflow: hidden;
      text-overflow: ellipsis;
      font-family: SFMono-Regular, Menlo, Consolas, monospace;
      color: #5c6378;
    }
    .tm-copy {
      padding: 2px;
      border: 0;
      border-radius: 4px;
      background: none;
      line-height: 0;
      cursor: pointer;
    }
    .tm-copy:hover {
      background: #eef1f6;
    }
    #app .tm-copy .v-icon {
      font-size: 14px;
      color: #8a91a6;
    }
    .tm-actions {
      flex: none;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    #app .tm-actions .v-btn {
      height: 30px;
      padding: 0 12px;
      border-radius: 7px;
      font-size: 13px;
      letter-spacing: normal;
      text-transform: none;
    }
    #app .tm-actions .v-btn.tm-more {
      min-width: 0;
      padding: 0 7px;
    }
    #app .tm-actions .v-btn.v-btn--outlined {
      border-color: #cfd5e3;
      background: #fff;
      color: #1b2440;
    }
    .tm-save-state {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      margin-right: 4px;
      font-size: 12.5px;
      white-space: nowrap;
      color: #5c6378;
    }
    .tm-dot {
      width: 8px;
      height: 8px;
      border-radius: 50%;
      background: #2e9d63;
    }
    .tm-save-state.is-dirty .tm-dot {
      background: #e0912b;
    }
    .tm-readonly {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 8px 20px;
      border-bottom: 1px solid #f1e3c4;
      background: #fdf6e7;
      font-size: 13px;
      color: #7a5310;
    }
    #app .tm-readonly .v-icon {
      color: inherit;
    }
    #app .tm-readonly .v-btn {
      margin-left: auto;
      border-radius: 7px;
      letter-spacing: normal;
      text-transform: none;
    }
    /* tree column: search and tree scroll on the left, tools stay in a vertical bar on the right */
    .tm-sidebar {
      display: flex;
      height: 100%;
    }
    .tm-tree-pane {
      flex: 1 1 auto;
      min-width: 0;
      height: 100%;
      overflow: auto;
    }
    .tm-sidebar-top {
      position: sticky;
      top: 0;
      z-index: 5;
      padding: 8px 12px;
      background: #fff;
    }
    /* compact search field: 32px high */
    #app .tm-sidebar-top .v-text-field--outlined.v-input--dense > .v-input__control > .v-input__slot {
      min-height: 32px !important;
    }
    #app .tm-sidebar-top .v-input__prepend-inner,
    #app .tm-sidebar-top .v-input__append-inner {
      margin-top: 4px !important;
    }
    #app .tm-sidebar-top input {
      font-size: 14px;
    }
    .tm-tree-tools {
      flex: none;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 2px;
      width: 40px;
      padding: 8px 0;
      border-left: 1px solid #eef0f5;
      background: #fff;
    }
    #app .tm-tree-tools .v-btn:not(.v-btn--disabled) .v-icon {
      color: #3c52a8;
    }
    .tm-tools-sep {
      width: 18px;
      height: 1px;
      margin: 4px 0;
      background: #e3e6ef;
    }
    /* tree (mockup: white panel, 13.5px rows, rounded highlight).
       The shared stylesheet narrows and borders tree levels for other pages; not here. */
    .tm-tree-pane {
      background: #fff;
      color: #1b2033;
    }
    .tm-tree-pane .nada-treeview-component {
      padding: 2px 6px 40px;
    }
    #app .tm-tree-pane .v-treeview-node__level {
      width: 18px;
      border: 0;
    }
    #app .tm-tree-pane .v-treeview-node__children .v-treeview-node__children .v-treeview-node__content {
      margin-left: 0;
    }
    #app .tm-tree-pane .v-treeview--dense .v-treeview-node__root {
      min-height: 32px;
      padding: 0 4px;
      border-radius: 7px;
    }
    #app .tm-tree-pane .v-treeview-node__root:hover {
      background: #f2f4fa;
    }
    #app .tm-tree-pane .v-treeview-node__root::before {
      display: none;
    }
    #app .tm-tree-pane .v-treeview-node__root.v-treeview-node--active {
      background: #eef1fb;
      color: #2f45a0 !important;
    }
    #app .tm-tree-pane .v-treeview-node__root.v-treeview-node--active .v-icon {
      color: #2f45a0;
    }
    #app .tm-tree-pane .v-treeview-node__label {
      font-size: 13.5px;
    }
    #app .tm-tree-pane .v-treeview-node__prepend {
      min-width: 0;
      margin-right: 4px;
    }
    #app .tm-tree-pane .v-treeview-node__prepend .v-icon.v-icon {
      font-size: 17px;
      color: #8a91a8;
    }
    #app .tm-tree-pane .v-treeview-node__toggle.v-icon {
      font-size: 18px;
      width: 18px;
      color: #5b6278;
    }
    #app .tm-tree-pane .v-treeview-node__prepend .v-icon.additional-item,
    #app .tm-tree-pane .additional-item { color: #6f42c1 !important; }

    /* properties panel: the form sits in a white card, like the project editor's section form.
       Inputs, labels and colours come from .section-form in styles.css. */
    .tm-props-col {
      background: #f6f7fb !important;
    }
    .tm-props-col .main-content-container {
      padding: 24px 24px 80px !important;
    }
    .tm-props {
      max-width: 860px;
      margin: 0 auto;
      padding: 20px 28px 28px;
      background: #fff;
      border: 1px solid #e3e6ef;
      border-radius: 12px;
      color: #1b2440;
      font-size: 14px;
    }
    /* overview (root of the tree): cards on the grey page, like the project overview */
    .tm-props.is-overview {
      max-width: 1180px;
      padding: 0;
      background: transparent;
      border: 0;
    }
    .tm-overview {
      display: flex;
      flex-direction: column;
      gap: 20px;
    }
    .tm-ov-facts {
      padding: 16px 20px;
    }
    .tm-ov-columns {
      display: grid;
      grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
      gap: 20px;
      align-items: start;
    }
    .tm-ov-col {
      display: flex;
      flex-direction: column;
      gap: 20px;
      min-width: 0;
    }
    @media (max-width: 1280px) {
      .tm-ov-columns { grid-template-columns: minmax(0, 1fr); }
    }
    .tm-ov-stats {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      padding: 14px 20px 16px;
      gap: 12px;
    }
    .tm-ov-stat b {
      display: block;
      font-size: 20px;
      font-weight: 600;
      color: #1b2440;
      line-height: 1.2;
    }
    .tm-ov-stat span {
      font-size: 12px;
      color: #5c6378;
    }
    .tm-ov-ok {
      display: flex;
      align-items: center;
      gap: 6px;
      padding: 8px 0;
      font-size: 13px;
      color: #1d6b47;
    }
    .tm-ov-check {
      padding: 10px 0;
    }
    .tm-ov-check + .tm-ov-check {
      border-top: 1px solid #eef0f5;
    }
    #app .tm-ov-check label {
      font-size: 13.5px;
    }
    #app .tm-ov-check .border.bg-light {
      background: #f6f7fb !important;
      border-color: #e3e6ef !important;
      border-radius: 8px;
    }
    .tm-ov-text {
      max-height: 220px;
      overflow: auto;
      padding: 6px 0 10px;
      font-size: 13.5px;
      line-height: 1.55;
      color: #1b2440;
      white-space: pre-wrap;
    }
    #app .tm-overview .page-btn {
      text-transform: none;
      letter-spacing: normal;
    }

    /* heading row: like the section header in the project editor, with a rule under it */
    .tm-p-head {
      display: flex;
      align-items: center;
      gap: 12px;
      margin: -20px -28px 20px;
      padding: 14px 28px 12px;
      border-bottom: 1px solid #eef0f5;
    }
    .tm-p-icon {
      flex: none;
      display: inline-grid;
      place-items: center;
      width: 36px;
      height: 36px;
      border-radius: 9px;
      background: #eef1fb;
    }
    #app .tm-p-icon .v-icon {
      color: #2f45a0;
      font-size: 19px;
    }
    .tm-p-head h2 {
      margin: 0;
      font-size: 16px;
      font-weight: 600;
      color: #1b2440;
      line-height: 1.3;
      word-break: break-word;
    }
    .tm-p-type {
      font-size: 12px;
      color: #8a91a6;
      margin-top: 2px;
    }
    #app .tm-props label:not(.v-label) {
      display: block;
      font-size: 13.5px;
      font-weight: 600;
      color: #1b2440;
      margin-bottom: 6px;
    }
    #app .tm-props h5 {
      font-size: 16px;
      font-weight: 650;
    }
    .tm-hint,
    #app .tm-props .text-secondary {
      font-size: 12.5px !important;
      line-height: 1.5;
      color: #5c6378 !important;
    }
    .tm-hint span + span { margin-left: 12px; }
    /* inputs: 8px corners on the outline too (section-form rounds the box only) */
    #app .tm-props .v-text-field--outlined fieldset {
      border-radius: 8px;
    }
    #app .tm-props .v-input textarea {
      margin-top: 6px;
    }
    /* single-line inputs and dropdowns: 32px (the project editor's 36px is too tall for this form) */
    #app .tm-props .v-text-field--outlined.v-input--dense:not(.v-textarea) > .v-input__control > .v-input__slot {
      min-height: 32px !important;
    }
    #app .tm-props .v-text-field--outlined.v-input--dense:not(.v-textarea) input {
      padding: 5px 0;
      max-height: 32px;
    }
    #app .tm-props .v-select.v-input--dense .v-select__selections {
      min-height: 32px !important;
      padding: 0 !important;
    }
    #app .tm-props .v-text-field--outlined.v-input--dense:not(.v-textarea) .v-input__append-inner,
    #app .tm-props .v-text-field--outlined.v-input--dense:not(.v-textarea) .v-input__prepend-inner {
      margin-top: 4px !important;
    }
    /* fields that cannot be changed (type of a section, read-only templates): flat grey, no outline */
    #app .tm-props .v-input--is-disabled.v-text-field--outlined fieldset {
      border-color: #e3e6ef !important;
      background: #f6f7fb;
    }
    #app .tm-props .v-input--checkbox .v-label {
      font-size: 13.5px;
      font-weight: 500;
      color: #1b2440;
    }
    /* key: monospace box */
    #app .tm-props .vue-key-field .border.rounded {
      background: #f1f4fa !important;
      border-color: #e3e6ef !important;
      border-radius: 8px !important;
      font-size: 12.5px !important;
      color: #5b6278;
    }
    /* root page: the blocks are sections of the white card, with a rule between them */
    #app .tm-props .elevation-2 {
      box-shadow: none !important;
      border: 0 !important;
      border-radius: 0;
      background: transparent !important;
      padding: 0 !important;
      margin: 0 0 20px !important;
    }
    #app .tm-props .tm-root > .elevation-2 + .elevation-2 {
      border-top: 1px solid #eef0f5 !important;
      padding-top: 20px !important;
    }
    #app .tm-props .tm-root h5 {
      font-size: 16px;
      font-weight: 600;
      color: #1b2440;
    }
    #app .tm-props .elevation-2 .border.bg-light {
      background: #f6f7fb !important;
      border-color: #e2e6f0 !important;
      border-radius: 8px;
    }
    /* tabs: plain words, underline on the open one */
    #app .tm-props .v-tabs {
      border-bottom: 1px solid #e2e6f0;
    }
    #app .tm-props .v-tab {
      text-transform: none;
      letter-spacing: normal;
      font-size: 13.5px;
      min-width: 0;
      padding: 0 12px;
    }
    /* tab contents line up with the fields above the tabs */
    #app .tm-props .v-tabs-items .v-window-item.p-3 {
      padding: 20px 0 0 !important;
    }
    #app .tm-props .v-tabs-items {
      background: transparent;
    }
  </style>


</head>

<body data-global-sidebar="editor">

  <?php

  $core_template = json_encode($core_template['template']);
  $core_template_arr = json_decode($core_template, true);

  $user_template = json_encode($user_template['template']);
  $user_template_arr = json_decode($user_template, true);

  //break template into smaller templates by spliting template ['items']
  $core_template_parts = array();
  $user_template_parts = array();

  //update template_parts
  get_template_part($core_template_arr['items'], null, $core_template_parts);
  //get_template_part($user_template_arr['items'], null, $user_template_parts);

  function get_template_part($items, $parent = null, &$output)
  {
    foreach ($items as $item) {
      if (isset($item['items'])) {
        $parent_ = isset($item['key']) ? $item['key'] : null;
        get_template_part($item['items'], $parent_, $output);
      }
      if (isset($item['key'])) {
        $item["parent"] = $parent;
        $output[$item['key']] = $item;
      }
    }
  }
  ?>

  <?php
  $user = $this->session->userdata('username');
  $this->load->library('Editor_acl');
  $can_template_admin = false;
  try {
    $can_template_admin = (bool)$this->editor_acl->has_access('template_manager', 'admin');
  } catch (Exception $e) {
    $can_template_admin = false;
  }
  $user_info = array_merge(array(
    'username' => $user,
    'user_id' => (int)$this->session->userdata('user_id'),
    'can_template_admin' => $can_template_admin,
    'is_logged_in' => !empty($user),
    'is_admin' => $this->ion_auth->is_admin(),
    'can_access_site_admin' => $this->ion_auth->can_access_site_admin(),
    'can_access_admin_dashboard' => $this->ion_auth->can_access_admin_dashboard(),
  ), registry_acl_user_info_flags());
  ?>

  <script>
    var CI = {
      'site_url': '<?php echo site_url(); ?>',
      'base_url': '<?php echo site_url(); ?>',
      'user_info': <?php echo json_encode($user_info); ?>
    };
    let user_template_info = <?php echo json_encode($user_template_info); ?>;
    let core_template = <?php echo $core_template; ?>;
    let core_template_parts = <?php echo json_encode($core_template_parts, JSON_PRETTY_PRINT); ?>;

    let user_template = <?php echo $user_template; ?>;
    let template_icon_url = <?php echo json_encode(isset($template_icon_url) ? $template_icon_url : null); ?>;
    let user_has_edit_access = <?php echo json_encode(isset($user_has_edit_access) ? $user_has_edit_access : false); ?>;
    let can_duplicate_template = <?php echo json_encode(!empty($can_duplicate_template)); ?>;
    let editor_project_modules = <?php echo json_encode(isset($editor_project_modules) ? $editor_project_modules : array(), JSON_HEX_APOS | JSON_HEX_TAG); ?>;
  </script>

  <div id="app" data-app>
    <v-app class="global-sidebar-app">

      <vue-global-site-header></vue-global-site-header>
      <global-sidebar active="templates"></global-sidebar>
      <alert-dialog></alert-dialog>
      <page-confirm-dialog></page-confirm-dialog>
      <v-toast></v-toast>

      <!-- dialogs of the ⋮ menu (same as the templates list) -->
      <template v-if="isEditable">
        <vue-template-share v-if="user_template_info.data_type !== 'admin_meta'" v-model="dialog_share" :template="user_template_info"></vue-template-share>
        <vue-template-acl v-else v-model="dialog_share" :template="user_template_info"></vue-template-acl>
        <vue-template-revision-history v-model="dialog_revisions" :template="user_template_info"></vue-template-revision-history>
        <vue-template-uuid v-model="dialog_uuid" :template="user_template_info" @update-uuid="onUidChanged"></vue-template-uuid>
      </template>

      <div class="pa-0 tm-page">

        <header class="tm-header">
          <span class="tm-type-icon">
            <img v-if="template_icon_url" :src="template_icon_url" alt="">
            <v-icon v-else>mdi-alpha-t-box-outline</v-icon>
          </span>
          <div class="tm-header-text">
            <h1 class="tm-title" dir="auto" :title="user_template_info.name">{{ user_template_info.name }}</h1>
            <div class="tm-meta">
              <span class="tm-badge" :class="'is-' + templateKind">
                <v-icon v-if="templateKind !== 'custom'" x-small>mdi-lock-outline</v-icon>{{ $t('template_kind_' + templateKind) }}
              </span>
              <span v-if="user_template_info.lang" class="tm-lang">{{ user_template_info.lang }}</span>
              <span v-if="user_template_info.version">{{ $t('version') }} {{ user_template_info.version }}</span>
              <span class="tm-uid">{{ user_template_info.uid }}</span>
              <button type="button" class="tm-copy" :title="$t('copy')" :aria-label="$t('copy') + ' UID'" @click="copyTemplateUid">
                <v-icon small>mdi-content-copy</v-icon>
              </button>
            </div>
          </div>

          <div class="tm-actions">
            <template v-if="isEditable">
              <span class="tm-save-state" :class="{'is-dirty': is_dirty}" role="status">
                <span class="tm-dot"></span>{{ is_dirty ? $t('unsaved_changes') : $t('saved') }}
              </span>
              <v-btn :color="is_dirty ? '#526bc7' : undefined" :dark="is_dirty" :outlined="!is_dirty" depressed small @click="saveTemplate()">
                <v-icon left small>mdi-content-save</v-icon>{{ $t('save') }}
              </v-btn>
            </template>
            <v-btn outlined depressed small @click="cancelTemplate()">
              <v-icon left small>mdi-arrow-left</v-icon>{{ $t('back_to_templates') }}
            </v-btn>

            <v-menu offset-y left>
              <template v-slot:activator="{ on, attrs }">
                <v-btn outlined depressed small class="tm-more" v-bind="attrs" v-on="on" :title="$t('more_actions')" :aria-label="$t('more_actions')">
                  <v-icon small>mdi-dots-vertical</v-icon>
                </v-btn>
              </template>
              <v-list dense class="datafiles-menu">
                <v-list-item v-if="can_duplicate_template" :disabled="duplicating" @click="duplicateTemplate()">
                  <v-list-item-icon><v-icon small>mdi-content-copy</v-icon></v-list-item-icon>
                  <v-list-item-title>{{ $t('duplicate') }}</v-list-item-title>
                </v-list-item>
                <v-list-item v-if="canSetDefaultTemplate && !user_template_info.default" @click="makeDefaultTemplate()">
                  <v-list-item-icon><v-icon small>mdi-check-circle-outline</v-icon></v-list-item-icon>
                  <v-list-item-title>{{ $t('make_default_for', {type: templateTypeName}) }}</v-list-item-title>
                </v-list-item>
                <v-divider v-if="can_duplicate_template || (canSetDefaultTemplate && !user_template_info.default)" class="my-1"></v-divider>

                <v-list-item @click="openTemplatePage('/templates/preview/')">
                  <v-list-item-icon><v-icon small>mdi-eye-outline</v-icon></v-list-item-icon>
                  <v-list-item-title>{{ $t('preview') }}</v-list-item-title>
                </v-list-item>
                <v-list-item @click="openTemplatePage('/templates/table/')">
                  <v-list-item-icon><v-icon small>mdi-table</v-icon></v-list-item-icon>
                  <v-list-item-title>{{ $t('template_as_table') }}</v-list-item-title>
                </v-list-item>
                <v-list-item @click="openTemplatePage('/templates/pdf/')">
                  <v-list-item-icon><v-icon small>mdi-file-pdf-box</v-icon></v-list-item-icon>
                  <v-list-item-title>{{ $t('pdf') }}</v-list-item-title>
                </v-list-item>
                <v-list-item @click="openTemplatePage('/api/templates/')">
                  <v-list-item-icon><v-icon small>mdi-code-json</v-icon></v-list-item-icon>
                  <v-list-item-title>{{ $t('export_json') }}</v-list-item-title>
                </v-list-item>

                <template v-if="isEditable">
                  <v-divider class="my-1"></v-divider>
                  <v-list-item @click="dialog_share = true">
                    <v-list-item-icon><v-icon small>mdi-account-multiple-outline</v-icon></v-list-item-icon>
                    <v-list-item-title>{{ $t('share') }}</v-list-item-title>
                  </v-list-item>
                  <v-list-item @click="dialog_revisions = true">
                    <v-list-item-icon><v-icon small>mdi-history</v-icon></v-list-item-icon>
                    <v-list-item-title>{{ $t('revisions') }}</v-list-item-title>
                  </v-list-item>
                  <v-list-item @click="changeTemplateUid()">
                    <v-list-item-icon><v-icon small>mdi-key-outline</v-icon></v-list-item-icon>
                    <v-list-item-title>{{ $t('change_template_uid') }}</v-list-item-title>
                  </v-list-item>
                  <template v-if="canDeleteTemplate">
                    <v-divider class="my-1"></v-divider>
                    <v-list-item class="datafiles-menu-danger" @click="deleteTemplate()">
                      <v-list-item-icon><v-icon small>mdi-delete-outline</v-icon></v-list-item-icon>
                      <v-list-item-title>{{ $t('delete') }}</v-list-item-title>
                    </v-list-item>
                  </template>
                </template>
              </v-list>
            </v-menu>
          </div>
        </header>

        <div v-if="!isEditable" class="tm-readonly" role="note">
          <v-icon small>mdi-lock-outline</v-icon>
          <span>{{ readOnlyMessage }}</span>
          <v-btn v-if="isReadOnlyTemplate && can_duplicate_template" small depressed dark color="#526bc7" :loading="duplicating" @click="duplicateTemplate">
            <v-icon left small>mdi-content-copy</v-icon>{{ $t('duplicate_to_edit') }}
          </v-btn>
        </div>

        <div class="tm-columns">

          <div class="tm-column tm-tree-col" :style="{ width: treeWidth + 'px' }">

            <div class="border-right tm-sidebar">
              <div class="tm-tree-pane">
                <div class="tm-sidebar-top">
                  <v-text-field
                    v-model="treeSearchQuery"
                    prepend-inner-icon="mdi-magnify"
                    :placeholder="$t('search_fields')"
                    hide-details
                    dense
                    outlined
                    clearable
                    class="search-field"
                  ></v-text-field>
                </div>

                <nada-treeview 
                    v-model="filteredUserTreeItems" 
                    :cut_fields="cut_fields" 
                    :initially_open="initiallyOpen" 
                    :tree_active_items="tree_active_items"
                    @initially-open="updateInitiallyOpen"
                    ></nada-treeview>
              </div>

              <div v-if="isEditable" class="tm-tree-tools" role="toolbar" :aria-label="$t('template_tree_actions')">
                <v-btn icon small :disabled="!ActiveCoreNode.type" :title="$t('tree_add_field')" :aria-label="$t('tree_add_field')" @click="addField()"><v-icon small>mdi-playlist-plus</v-icon></v-btn>
                <v-btn icon small :disabled="!ActiveNodeIsField" :title="$t('tree_remove_field')" :aria-label="$t('tree_remove_field')" @click="removeField()"><v-icon small>mdi-playlist-remove</v-icon></v-btn>
                <span class="tm-tools-sep"></span>
                <v-btn icon small :disabled="!(ActiveNode && (ActiveNode.type=='section_container' || ActiveNode.type=='section'))" :title="$t('tree_add_section')" :aria-label="$t('tree_add_section')" @click="addSection()"><v-icon small>mdi-folder-plus-outline</v-icon></v-btn>
                <v-btn icon small :disabled="!(ActiveNode && ActiveNode.type=='section')" :title="$t('tree_remove_section')" :aria-label="$t('tree_remove_section')" @click="removeField()"><v-icon small>mdi-folder-remove-outline</v-icon></v-btn>
                <span class="tm-tools-sep"></span>
                <v-btn icon small :disabled="!canMoveActiveNode" :title="$t('move_up')" :aria-label="$t('move_up')" @click="moveUp()"><v-icon small>mdi-arrow-up</v-icon></v-btn>
                <v-btn icon small :disabled="!canMoveActiveNode" :title="$t('move_down')" :aria-label="$t('move_down')" @click="moveDown()"><v-icon small>mdi-arrow-down</v-icon></v-btn>
                <span class="tm-tools-sep"></span>
                <v-btn icon small :disabled="!ActiveNodeIsField" :title="$t('tree_cut_field')" :aria-label="$t('tree_cut_field')" @click="cutField()"><v-icon small>mdi-content-cut</v-icon></v-btn>
                <v-btn icon small :disabled="!(ActiveNode && ActiveNode.type=='section' && cut_fields.length>0)" :title="$t('tree_paste_field')" :aria-label="$t('tree_paste_field')" @click="pasteField()"><v-icon small>mdi-content-paste</v-icon></v-btn>

                <template v-if="showCustomFieldMenu">
                  <span class="tm-tools-sep"></span>
                  <v-menu offset-x>
                    <template v-slot:activator="{ on, attrs }">
                      <v-btn icon small v-bind="attrs" v-on="on" :title="$t('add_custom_field')" :aria-label="$t('add_custom_field')"><v-icon small>mdi-text-box-plus-outline</v-icon></v-btn>
                    </template>
                    <v-list dense>
                      <v-list-item v-if="showCustomField" :disabled="!canAddCustomField" @click="addAdditionalField()">
                        <v-list-item-icon><v-icon small>mdi-text-box-plus-outline</v-icon></v-list-item-icon>
                        <v-list-item-title>{{ $t('add_custom_field') }}</v-list-item-title>
                      </v-list-item>
                      <v-list-item v-if="showCustomArrayField" :disabled="!canAddCustomArrayField" @click="addAdditionalFieldArray()">
                        <v-list-item-icon><v-icon small>mdi-table-large-plus</v-icon></v-list-item-icon>
                        <v-list-item-title>{{ $t('add_custom_table_field') }}</v-list-item-title>
                      </v-list-item>
                      <v-list-item v-if="showCustomArrayField" :disabled="!canAddCustomArrayField" @click="addAdditionalFieldNestedArray()">
                        <v-list-item-icon><v-icon small>mdi-file-tree</v-icon></v-list-item-icon>
                        <v-list-item-title>{{ $t('add_custom_nested_field') }}</v-list-item-title>
                      </v-list-item>
                    </v-list>
                  </v-menu>
                </template>
              </div>
            </div>
          </div>

          <!-- drag to resize the tree; arrow keys when focused, double-click to reset -->
          <div
            class="tm-resizer"
            role="separator"
            aria-orientation="vertical"
            tabindex="0"
            :aria-label="$t('resize_tree')"
            :title="$t('resize_tree')"
            :aria-valuenow="treeWidth"
            :aria-valuemin="treeWidthMin"
            :aria-valuemax="treeWidthMax"
            @mousedown.prevent="startTreeResize"
            @dblclick="setTreeWidth(treeWidthDefault)"
            @keydown.left.prevent="setTreeWidth(treeWidth - 16)"
            @keydown.right.prevent="setTreeWidth(treeWidth + 16)"
          ></div>

          <!--content section-->
          <div class="tm-column tm-props-col">



            <!-- content -->
            <div class="main-content-container p-3 tm-column-scroll">

              <div class="tm-props section-form" :class="{'is-overview': isOverview}">
                <?php echo $this->load->view('template_manager/edit_content', null, true); ?>
              </div>
            </div>

          </div>
          <!-- end content -->

          <!-- available items: fields from the schema to add to the selected section -->
          <aside v-if="isEditable && !isOverview" class="tm-side" :aria-label="$t('available_items')">
            <div class="tm-side-head">{{ $t('available_items') }}</div>
            <div class="tm-side-body">
              <nada-treeview-field
                v-if="ActiveNode && (ActiveNode.type=='section' || ActiveNode.type=='array' || ActiveNode.type=='nested_array')"
                v-model="CoreTreeItems"
              ></nada-treeview-field>
              <div v-else class="tm-side-empty">{{ $t('available_items_select_section') }}</div>
            </div>
          </aside>

        </div>

      </div>
    </v-app>
  </div>

  <script>
    //global js functions
    function getTreeKeys(tree_items, output) {
      tree_items.forEach(item => {
        if (item.items) {
          getTreeKeys(item.items, output);
        }
        if (item.key) {
          output.push(item.key);
        }
      });

      return Array.from(new Set(output));
    }

    // Rewrite template item-form prefixes to schema array names
    // e.g. variable.name → variables.name (aliases: {variable:'variables'})
    function resolveTemplateKeyToSchema(key, aliases) {
      if (!key || !aliases || typeof aliases !== 'object') {
        return key;
      }
      const parts = String(key).split('.');
      const mapped = aliases[parts[0]];
      if (!mapped) {
        return key;
      }
      parts[0] = mapped;
      return parts.join('.');
    }

    // Reverse: schema path → preferred template key for autocomplete
    function resolveSchemaKeyToTemplate(key, aliases) {
      if (!key || !aliases || typeof aliases !== 'object') {
        return key;
      }
      const reverse = {};
      Object.keys(aliases).forEach(function(templatePrefix) {
        reverse[aliases[templatePrefix]] = templatePrefix;
      });
      const parts = String(key).split('.');
      const mapped = reverse[parts[0]];
      if (!mapped) {
        return key;
      }
      parts[0] = mapped;
      return parts.join('.');
    }

    // Each dot-separated segment must be a valid identifier (dots allowed for nested array bindings).
    function templateKeyHasValidSegments(key) {
      if (key === null || key === undefined || String(key) === '') {
        return false;
      }
      const parts = String(key).split('.');
      if (parts.indexOf('') !== -1) {
        return false;
      }
      for (let i = 0; i < parts.length; i++) {
        if (parts[i].match(/^[a-zA-Z0-9:_-]+$/) == null) {
          return false;
        }
      }
      return true;
    }

    // Collect persisted, non-structural template field keys (excluding array/nested_array item props).
    function collectPersistedTemplateFields(items, out) {
      if (!items || !Array.isArray(items)) {
        return out;
      }
      const structural = {
        section: true,
        section_container: true,
        template_root: true,
        template_description: true,
        nested_section: true,
        object: true
      };
      for (let i = 0; i < items.length; i++) {
        const item = items[i];
        if (!item) {
          continue;
        }
        const isStructural = !!(item.type && structural[item.type]);
        const isUiOnly = typeof isUiOnlyTemplateSectionNode === 'function' && isUiOnlyTemplateSectionNode(item);
        if (item.key && !isStructural && !isUiOnly) {
          out.push({
            key: String(item.key),
            type: item.type || 'field',
            title: item.title || item.key
          });
        }
        if (item.items && Array.isArray(item.items)) {
          collectPersistedTemplateFields(item.items, out);
        }
      }
      return out;
    }

    // Find a dot-path prefix collision (e.g. "options" vs "options.category") for a single key.
    function findTemplateKeyPathConflictForKey(items, key, excludeKey) {
      if (!key) {
        return null;
      }
      const target = String(key);
      const excluded = excludeKey ? String(excludeKey) : null;
      const fields = collectPersistedTemplateFields(items, []);
      for (let i = 0; i < fields.length; i++) {
        const other = fields[i];
        if (other.key === target || (excluded && other.key === excluded)) {
          continue;
        }
        if (target.indexOf(other.key + '.') === 0) {
          return { key: other.key, type: other.type, relation: 'parent' };
        }
        if (other.key.indexOf(target + '.') === 0) {
          return { key: other.key, type: other.type, relation: 'child' };
        }
      }
      return null;
    }

    // Find all persisted fields with dot-path prefix collisions in a template tree.
    function findTemplateKeyPathConflicts(items) {
      const fields = collectPersistedTemplateFields(items, []);
      const conflicts = [];
      for (let i = 0; i < fields.length; i++) {
        const a = fields[i];
        for (let j = 0; j < fields.length; j++) {
          if (i === j) {
            continue;
          }
          const b = fields[j];
          if (a.key.indexOf(b.key + '.') === 0) {
            conflicts.push({ field: a, conflict: { key: b.key, type: b.type, relation: 'parent' } });
            break;
          }
          if (b.key.indexOf(a.key + '.') === 0) {
            conflicts.push({ field: a, conflict: { key: b.key, type: b.type, relation: 'child' } });
            break;
          }
        }
      }
      return conflicts;
    }

    // Layout-only section nodes (not persisted schema paths).
    function isUiOnlySectionKeyName(key) {
      if (key === null || key === undefined) {
        return false;
      }
      const k = String(key);
      if (/^section-\d+$/.test(k)) {
        return true;
      }
      if (k === 'series_section' || k.endsWith('_section') || k.endsWith('-section')) {
        return true;
      }
      return false;
    }

    function isUiOnlyTemplateSectionNode(node) {
      if (!node || typeof node !== 'object') {
        return false;
      }
      if (node.type === 'section') {
        return true;
      }
      return isUiOnlySectionKeyName(node.key);
    }

    function isAcceptedSchemaKey(key, schemaKeys, aliases) {
      if (!key || !schemaKeys || !schemaKeys.length) {
        return false;
      }
      if (schemaKeys.indexOf(key) !== -1) {
        return true;
      }
      const resolved = resolveTemplateKeyToSchema(key, aliases);
      if (resolved !== key && schemaKeys.indexOf(resolved) !== -1) {
        return true;
      }
      // prop_key paths may embed UI-only section segments; compare without them.
      const normalizedKey = normalizeTemplateSchemaPath(key);
      if (normalizedKey && normalizedKey !== key && isAcceptedSchemaKey(normalizedKey, schemaKeys, aliases)) {
        return true;
      }
      if (normalizedKey && normalizedKey !== key) {
        const normalizedResolved = resolveTemplateKeyToSchema(normalizedKey, aliases);
        if (schemaKeys.indexOf(normalizedResolved) !== -1) {
          return true;
        }
      }
      const parts = String(key).split('.').filter(function(part) {
        return !isUiOnlySectionKeyName(part);
      });
      const stripped = parts.join('.');
      if (stripped && stripped !== key && schemaKeys.indexOf(stripped) !== -1) {
        return true;
      }
      if (stripped && stripped !== key) {
        const strippedResolved = resolveTemplateKeyToSchema(stripped, aliases);
        if (schemaKeys.indexOf(strippedResolved) !== -1) {
          return true;
        }
      }
      const keyLower = String(key).toLowerCase();
      for (let i = 0; i < schemaKeys.length; i++) {
        if (String(schemaKeys[i]).toLowerCase() === keyLower) {
          return true;
        }
      }
      return false;
    }

    function joinTemplateSchemaPath(parentKey, relativeKey) {
      if (!parentKey) {
        return relativeKey || '';
      }
      if (!relativeKey) {
        return parentKey;
      }
      if (relativeKey.indexOf(parentKey + '.') === 0) {
        return relativeKey;
      }
      return parentKey + '.' + relativeKey;
    }

    function dedupeAdjacentPathSegments(path) {
      if (!path) {
        return path;
      }
      const parts = String(path).split('.');
      const out = [];
      for (let i = 0; i < parts.length; i++) {
        if (i > 0 && parts[i] === parts[i - 1]) {
          continue;
        }
        out.push(parts[i]);
      }
      return out.join('.');
    }

    function stripUiSegmentsFromTemplatePath(path) {
      if (!path) {
        return path;
      }
      return String(path).split('.').filter(function(part) {
        return part && !isUiOnlySectionKeyName(part);
      }).join('.');
    }

    function collapseRepeatedPathBlocks(path) {
      let parts = String(path).split('.').filter(function(part) {
        return part !== '';
      });
      if (parts.length < 2) {
        return parts.join('.');
      }
      let changed = true;
      while (changed && parts.length > 1) {
        changed = false;
        const maxBlock = Math.min(Math.floor(parts.length / 2), 10);
        for (let blockLen = maxBlock; blockLen >= 1; blockLen--) {
          for (let start = 0; start + 2 * blockLen <= parts.length; start++) {
            let match = true;
            for (let j = 0; j < blockLen; j++) {
              if (parts[start + j] !== parts[start + blockLen + j]) {
                match = false;
                break;
              }
            }
            if (match) {
              parts.splice(start + blockLen, blockLen);
              changed = true;
              break;
            }
          }
          if (changed) {
            break;
          }
        }
      }
      return parts.join('.');
    }

    function normalizeTemplateSchemaPath(path) {
      if (!path) {
        return path;
      }
      let normalized = stripUiSegmentsFromTemplatePath(path);
      normalized = dedupeAdjacentPathSegments(normalized);
      normalized = collapseRepeatedPathBlocks(normalized);
      return normalized;
    }

    function schemaPathCandidatesForField(field, userTreeItems) {
      const candidates = [];
      const seen = {};

      function add(path) {
        if (!path) {
          return;
        }
        const variants = [
          path,
          dedupeAdjacentPathSegments(path),
          normalizeTemplateSchemaPath(path)
        ];
        for (let i = 0; i < variants.length; i++) {
          const candidate = variants[i];
          if (candidate && !seen[candidate]) {
            seen[candidate] = true;
            candidates.push(candidate);
          }
        }
      }

      if (!field) {
        return candidates;
      }

      if (field.prop_key) {
        add(field.prop_key);
      }
      if (field.key) {
        add(field.key);
      }

      const arrayParentKey = findNestedArrayParentKeyForField(userTreeItems, field);
      if (arrayParentKey) {
        if (field.key) {
          add(joinTemplateSchemaPath(arrayParentKey, field.key));
        }
        if (field.prop_key) {
          add(joinTemplateSchemaPath(arrayParentKey, field.prop_key));
        }
      }

      addBoundingBoxSchemaPathCandidates(field, userTreeItems, add);

      return candidates;
    }

    function addBoundingBoxSchemaPathCandidates(field, userTreeItems, addFn) {
      if (!field || !userTreeItems || typeof addFn !== 'function') {
        return;
      }

      function fieldMatchesMappedPath(mappedPath) {
        if (!mappedPath) {
          return false;
        }
        const last = mappedPath.split('.').pop();
        return field.key === mappedPath
          || field.prop_key === mappedPath
          || field.key === last
          || field.prop_key === last;
      }

      function searchProps(props, arrayParentKey) {
        if (!props || !Array.isArray(props)) {
          return;
        }
        for (let i = 0; i < props.length; i++) {
          const prop = props[i];
          if (!prop) {
            continue;
          }
          if (prop.display_type === 'bounding_box' && prop.bounding_box_options && prop.props) {
            for (let c = 0; c < prop.props.length; c++) {
              if (prop.props[c] !== field) {
                continue;
              }
              const opts = prop.bounding_box_options;
              Object.keys(opts).forEach(function(optKey) {
                const mappedPath = opts[optKey];
                if (fieldMatchesMappedPath(mappedPath)) {
                  addFn(joinTemplateSchemaPath(arrayParentKey, mappedPath));
                }
              });
              return;
            }
          }
          if (prop.props) {
            searchProps(prop.props, arrayParentKey);
          }
        }
      }

      function walk(nodes) {
        if (!nodes || !Array.isArray(nodes)) {
          return;
        }
        for (let i = 0; i < nodes.length; i++) {
          const item = nodes[i];
          if (!item) {
            continue;
          }
          if ((item.type === 'array' || item.type === 'nested_array') && item.props) {
            const arrayKey = item.prop_key || item.key;
            searchProps(item.props, arrayKey);
          }
          if (item.items) {
            walk(item.items);
          }
        }
      }

      walk(userTreeItems);
    }

    function resolveTemplatePropSchemaPath(field, userTreeItems, schemaKeys, aliases) {
      const candidates = schemaPathCandidatesForField(field, userTreeItems);
      if (schemaKeys && schemaKeys.length) {
        for (let i = 0; i < candidates.length; i++) {
          if (isAcceptedSchemaKey(candidates[i], schemaKeys, aliases)) {
            return candidates[i];
          }
        }
      }
      const normalized = field && (field.prop_key || field.key)
        ? normalizeTemplateSchemaPath(field.prop_key || field.key)
        : '';
      if (normalized) {
        return normalized;
      }
      return field && (field.prop_key || field.key) ? (field.prop_key || field.key) : '';
    }

    function computeTemplatePropKey(prop, parent, userTreeItems, schemaKeys, aliases) {
      if (!prop || !prop.key) {
        return '';
      }
      const fieldRef = prop;
      const candidates = schemaPathCandidatesForField(fieldRef, userTreeItems);
      if (schemaKeys && schemaKeys.length) {
        for (let i = 0; i < candidates.length; i++) {
          if (isAcceptedSchemaKey(candidates[i], schemaKeys, aliases)) {
            return candidates[i];
          }
        }
      }
      const arrayParentKey = findNestedArrayParentKeyForField(userTreeItems, fieldRef);
      if (arrayParentKey) {
        return joinTemplateSchemaPath(arrayParentKey, prop.key);
      }
      if (parent) {
        const parentPath = parent.prop_key || parent.key || '';
        if (parentPath) {
          return joinTemplateSchemaPath(parentPath, prop.key);
        }
      }
      return prop.key;
    }

    // Props under nested_array rows often use paths relative to the array item (e.g. geographicBoundingBox.*).
    function findNestedArrayParentKeyForField(items, fieldNode) {
      if (!items || !fieldNode) {
        return null;
      }

      function searchProps(props, arrayParentKey) {
        if (!props || !Array.isArray(props)) {
          return null;
        }
        for (let i = 0; i < props.length; i++) {
          const prop = props[i];
          if (prop === fieldNode) {
            return arrayParentKey;
          }
          if (prop.props) {
            const nested = searchProps(prop.props, arrayParentKey);
            if (nested !== null) {
              return nested;
            }
          }
        }
        return null;
      }

      function walk(nodes) {
        if (!nodes || !Array.isArray(nodes)) {
          return null;
        }
        for (let i = 0; i < nodes.length; i++) {
          const item = nodes[i];
          if (!item) {
            continue;
          }
          if ((item.type === 'array' || item.type === 'nested_array') && item.props) {
            const arrayKey = item.prop_key || item.key;
            const hit = searchProps(item.props, arrayKey);
            if (hit !== null) {
              return hit;
            }
          }
          if (item.items) {
            const deep = walk(item.items);
            if (deep !== null) {
              return deep;
            }
          }
        }
        return null;
      }

      return walk(items);
    }

    function isTemplateFieldAcceptedBySchema(field, userTreeItems, schemaKeys, aliases) {
      if (!field) {
        return false;
      }
      const candidates = schemaPathCandidatesForField(field, userTreeItems);
      for (let i = 0; i < candidates.length; i++) {
        if (isAcceptedSchemaKey(candidates[i], schemaKeys, aliases)) {
          return true;
        }
      }
      return false;
    }

    // Extension / free-form keys under additional (and nested paths like additional.kv.key)
    function isAdditionalTemplateKey(key) {
      if (!key) {
        return false;
      }
      const k = String(key);
      return k === 'additional' || k.indexOf('additional.') === 0;
    }

    // Custom/extension field nodes (including nested/array custom fields outside additional.*)
    function isExtensionTemplateNode(node) {
      if (!node || typeof node !== 'object') {
        return false;
      }
      return node.is_additional === true || node.is_additional === 1 || node.is_additional === '1';
    }

    <?php include_once __DIR__ . '/vue-field-key-component.js'; ?>
    <?php include_once __DIR__ . '/vue-field-custom-key-component.js'; ?>
    <?php include_once __DIR__ . '/vue-prop-key-component.js'; ?>
    <?php include_once __DIR__ . '/vue-tree-component.js'; ?>
    <?php include_once __DIR__ . '/vue-tree-field-component.js'; ?>
    <?php include_once __DIR__ . '/vue-table-grid-component.js'; ?>
    <?php include_once __DIR__ . '/vue-validation-rules-component.js'; ?>
    <?php include_once __DIR__ . '/../metadata_editor/vue-global-field-enum-util.js'; ?>
    <?php include_once __DIR__ . '/../metadata_editor/vue-global-codelist-picker-components.js'; ?>
    <?php include_once __DIR__ . '/../metadata_editor/vue-global-codelist-codes-grid-component.js'; ?>
    <?php include_once __DIR__ . '/vue-template-controlled-vocabulary-component.js'; ?>
    <?php include_once __DIR__ . '/vue-prop-edit-component.js'; ?>
    <?php echo $this->load->view("vue/vue-global-eventbus.js", null, true); ?>
    <?php echo $this->load->view("vue/vue-alert-dialog-component.js", null, true); ?>
    <?php echo $this->load->view("metadata_editor/vue-toast-component.js", null, true); ?>
    <?php echo $this->load->view("metadata_editor/vue-page-confirm-component.js", null, true); ?>
    <?php echo $this->load->view("project/short-date.js", null, true); ?>
    <?php echo $this->load->view("project/user-initials.js", null, true); ?>
    Vue.component('VueJsonPretty', VueJsonPretty.default);
    <?php include_once __DIR__ . '/../templates/vue-template-people-component.js'; ?>
    <?php include_once __DIR__ . '/../templates/vue-template-share-component.js'; ?>
    <?php include_once __DIR__ . '/../templates/vue-template-acl-component.js'; ?>
    <?php include_once __DIR__ . '/../templates/vue-template-revision-history.js'; ?>
    <?php include_once __DIR__ . '/../templates/vue-template-uuid-component.js'; ?>
    <?php echo $this->load->view("editor_common/global-site-header-component.js", null, true); ?>
    <?php echo $this->load->view("editor_common/global-sidebar-component.js", null, true); ?>


    const translation_messages = {
      default: <?php echo json_encode($translations,JSON_HEX_APOS);?>
    }

    const i18n = new VueI18n({
      locale: 'default', // set locale
      messages: translation_messages, // set locale messages
    });

    Vue.mixin({
      methods: {
                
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

    const store = new Vuex.Store({
      state: {
        active_node: {},
        active_core_node: {},

        //templates
        core_template: core_template,
        user_template: user_template,

        //template items uses core_template and user_template
        core_tree_items: [],
        user_tree_items: [],

        //template parts by key
        core_template_parts: core_template_parts,
        //user_template_parts: user_template_parts,

        //keys only
        core_tree_keys: [], //default system template keys
        user_tree_keys: [], //custom user defined template keys

        user_template_info: user_template_info,

        // schema field paths for key validation / autocomplete (dotted keys)
        schema_field_keys: [],
        schema_fields: [],
        schema_key_aliases: {},
        schema_fields_loaded: false,
        schema_fields_error: null

      },
      mutations: {
        activeNode(state, node) {
          state.active_node = node;
        },
        activeCoreNode(state, node) {
          state.active_core_node = node;
        },
        setSchemaFields(state, payload) {
          state.schema_field_keys = payload.keys || [];
          state.schema_fields = payload.fields || [];
          state.schema_key_aliases = payload.key_aliases || {};
          state.schema_fields_loaded = true;
          state.schema_fields_error = payload.error || null;
        }
      },
      getters: {
        getActiveNode(state) {
          return state.active_node;
        },
        getUnusedFields(state) {
          return _.difference(state.core_tree_keys, state.user_tree_keys);
        },
        getCoreTreeKeys: function(state) {
          let items = [];
          items = getTreeKeys(state.core_tree_items, items);
          return items;
        },
        getUserTreeKeys: function(state) {
          let items = [];
          items = getTreeKeys(state.user_tree_items, items);
          return items;
        },
        getSchemaFieldKeys: function(state) {
          return state.schema_field_keys;
        },
        getSchemaKeyAliases: function(state) {
          return state.schema_key_aliases || {};
        },
        getSchemaFieldByDottedKey: function(state) {
          return function(dottedKey) {
            if (!dottedKey) {
              return null;
            }
            const aliases = state.schema_key_aliases || {};
            const resolved = resolveTemplateKeyToSchema(dottedKey, aliases);
            const fields = state.schema_fields || [];
            for (let i = 0; i < fields.length; i++) {
              if (fields[i].key === resolved || fields[i].key === dottedKey) {
                return fields[i];
              }
            }
            return null;
          };
        },
        getUnusedSchemaFieldKeys: function(state) {
          let used = [];
          used = getTreeKeys(state.user_tree_items, used);
          // Normalize used keys to schema form so alias prefixes match
          const aliases = state.schema_key_aliases || {};
          const usedResolved = used.map(function(k) {
            return resolveTemplateKeyToSchema(k, aliases);
          });
          const unusedSchema = _.difference(state.schema_field_keys, usedResolved);
          // Prefer template-convention prefixes in autocomplete (variable.* not variables.*)
          return unusedSchema.map(function(k) {
            return resolveSchemaKeyToTemplate(k, aliases);
          });
        }

      },
      actions: {

        get_tree_keys({
          commit
        }, tree_items, output) {
          tree_items.forEach(item => {
            if (item.items) {
              this.get_tree_keys({
                commit
              }, item.items, output);
            }
            if (item.key) {
              output.push(item.key);
            }
          });

          return Array.from(new Set(output));
        }
      }
    })

    new Vue({
      el: "#app",
      i18n,
      store,
      vuetify: new Vuetify({
        theme: {
          themes: {
            light: {
              primary: '#526bc7',
              "primary-dark": '#0c1a4d'
            }
          }
        }
      }),
      data() {
        return {
          user_template_info: user_template_info,
          initiallyOpen: ['template_root'],
          tree_active_items: [],
          is_dirty: false,
          deep_link_ready: false,
          treeSearchQuery: '',
          user_has_edit_access: user_has_edit_access,
          can_duplicate_template: can_duplicate_template,
          duplicating: false,
          dialog_share: false,
          dialog_revisions: false,
          overview_people: [],
          overview_revisions: [],
          overview_revisions_total: 0,
          dialog_uuid: false,
          // tree column width (tree + tool bar), kept between visits
          treeWidthDefault: 340,
          treeWidthMin: 240,
          treeWidthMax: 640,
          treeWidth: (function() {
            try {
              const saved = parseInt(localStorage.getItem('tm_tree_width'), 10);
              if (saved >= 240 && saved <= 640) {
                return saved;
              }
            } catch (e) {}
            return 340;
          })(),
          editor_project_modules: typeof editor_project_modules !== 'undefined' ? editor_project_modules : [],
          files: {
            html: 'mdi-language-html5',
            js: 'mdi-nodejs',
            json: 'mdi-code-json',
            md: 'mdi-language-markdown',
            pdf: 'mdi-file-pdf',
            png: 'mdi-file-image',
            txt: 'mdi-file-document-outline',
            xls: 'mdi-file-excel',
          },
          tree: [],

          tab: '',
          field_data_types: [
            "string",
            "number",
            "integer",
            "boolean"
          ],
          field_display_types: [
            "text",
            "textarea",
            "date",
            "dropdown",
            "dropdown-custom"
          ],
          field_content_formats: {
            "text": "Text",
            "html": "HTML",
            "markdown": "Markdown",
            "latex": "LaTeX",
            "json": "JSON"
          },
          field_date_formats: [
            { value: "partial", text: "Partial date (YYYY, YYYY-MM, or YYYY-MM-DD)" },
            { value: "date", text: "Date (YYYY-MM-DD)" },
            { value: "year-month", text: "Year and month (YYYY-MM)" },
            { value: "year", text: "Year (YYYY)" },
            { value: "datetime", text: "Date and time (ISO 8601)" }
          ],
          
          field_types: [
            "string",
            "number",
            "date",
            "boolean",
            "array",
            "nested_array",
            "simple_array"
            /*"number",
            "date",
            "boolean"*/
          ],
          cut_fields: [],
          template_icon_url: template_icon_url,
          enum_store_options:[
            {
              "value":"both",
              "label":"Label with code"
            },
            {
              "value":"code",
              "label":"Code"
            },
            {
              "value":"label",
              "label":"Label"
            }            
          ],
          schemaAlignmentIssues: [],
          schemaAlignmentWarnings: [],
          schemaAlignmentLoaded: false,
        }
      },
      created: function() {
        this.loadOverview();
        this.init_template();
        this.init_tree();
        this.loadSchemaFields();
        this.loadSchemaAlignment();
        // Reset dirty state after initialization to prevent false positives
        this.$nextTick(() => {
          this.is_dirty = false;
          this.applyDeepLinkFromUrl();
          this.deep_link_ready = true;
        });
        let vm=this;
        window.addEventListener('beforeunload', function(event) {
          return vm.onWindowUnload(event);
        });
        window.addEventListener('popstate', function() {
          if (!vm.deep_link_ready) {
            return;
          }
          vm.applyDeepLinkFromUrl();
        });
      },
      methods: {

        getDeepLinkKeyFromUrl: function() {
          try {
            const params = new URLSearchParams(window.location.search || '');
            const queryKey = params.get('key');
            if (queryKey) {
              return queryKey;
            }
          } catch (e) {}

          const hash = (window.location.hash || '').replace(/^#/, '');
          if (!hash) {
            return null;
          }
          if (hash.indexOf('key=') === 0) {
            try {
              return decodeURIComponent(hash.substring(4));
            } catch (e) {
              return hash.substring(4);
            }
          }
          // Bare hash path, e.g. #metadata_information.title
          if (hash.indexOf('=') === -1 && hash !== 'template_root' && hash !== 'template_description') {
            try {
              return decodeURIComponent(hash);
            } catch (e) {
              return hash;
            }
          }
          return null;
        },
        setDeepLinkKeyInUrl: function(key) {
          try {
            const url = new URL(window.location.href);
            if (!key || key === 'template_root' || key === 'template_description') {
              url.searchParams.delete('key');
            } else {
              url.searchParams.set('key', key);
            }

            // Prefer query param; clear deep-link-style hashes
            const hash = (url.hash || '').replace(/^#/, '');
            if (hash && (hash.indexOf('key=') === 0 || (hash.indexOf('=') === -1 && hash.indexOf('.') !== -1))) {
              url.hash = '';
            }

            const next = url.pathname + url.search + url.hash;
            const current = window.location.pathname + window.location.search + window.location.hash;
            if (next !== current) {
              history.replaceState(history.state, '', next);
            }
          } catch (e) {}
        },
        getActiveNodeDeepLinkKey: function(node) {
          if (!node) {
            return null;
          }
          if (node.type === 'template_root' || node.type === 'template_description') {
            return null;
          }
          // Prefer absolute prop_key for array props (avoids relative key collisions)
          if (node.prop_key && (node.isProp || node.is_prop)) {
            return node.prop_key;
          }
          return node.key || node.prop_key || null;
        },
        applyDeepLinkFromUrl: function() {
          const key = this.getDeepLinkKeyFromUrl();
          if (!key) {
            return false;
          }
          return this.selectTemplateNodeByKey(key);
        },

        loadSchemaFields: function(){
          const dataType = this.user_template_info && this.user_template_info.data_type
            ? this.user_template_info.data_type
            : null;

          if (!dataType || dataType === 'custom') {
            store.commit('setSchemaFields', { keys: [], fields: [], key_aliases: {} });
            return;
          }

          const url = CI.base_url + '/api/schemas/fields/' + encodeURIComponent(dataType) + '?format=dotted';
          axios.get(url)
            .then(response => {
              const data = response.data || {};
              store.commit('setSchemaFields', {
                keys: data.keys || [],
                fields: data.fields || [],
                key_aliases: data.template_key_aliases || data.key_aliases || {}
              });
            })
            .catch(error => {
              const message = (error.response && error.response.data && error.response.data.message)
                ? error.response.data.message
                : (error.message || 'Failed to load schema fields');
              store.commit('setSchemaFields', {
                keys: [],
                fields: [],
                key_aliases: {},
                error: message
              });
            });
        },
        loadSchemaAlignment: function(){
          const uid = this.user_template_info && this.user_template_info.uid
            ? this.user_template_info.uid
            : null;
          const dataType = this.user_template_info && this.user_template_info.data_type
            ? this.user_template_info.data_type
            : null;

          if (!uid || !dataType || dataType === 'custom') {
            this.schemaAlignmentIssues = [];
            this.schemaAlignmentWarnings = [];
            this.schemaAlignmentLoaded = true;
            return;
          }

          const url = CI.base_url + '/api/templates/template/' + encodeURIComponent(uid)
            + '?include=schema_alignment';

          axios.get(url)
            .then(response => {
              const data = response.data || {};
              const alignment = data.schema_alignment || {};
              this.schemaAlignmentIssues = alignment.issues || [];
              this.schemaAlignmentWarnings = alignment.warnings || [];
              this.schemaAlignmentLoaded = true;
            })
            .catch(() => {
              this.schemaAlignmentIssues = [];
              this.schemaAlignmentWarnings = [];
              this.schemaAlignmentLoaded = true;
            });
        },
        
        onWindowUnload: function(event){
          if (!this.is_dirty){
            return null;
          }

          let message=this.$t('unsaved_changes');

          event.returnValue = message;
          return message;
        },
        formatDate: function(timestamp) {
          if (!timestamp) return '';
          // Handle Unix timestamp (seconds) - convert to milliseconds if needed
          const date = new Date(timestamp * 1000);
          // Check if date is valid
          if (isNaN(date.getTime())) return '';
          // Format as: YYYY-MM-DD HH:MM:SS
          const year = date.getFullYear();
          const month = String(date.getMonth() + 1).padStart(2, '0');
          const day = String(date.getDate()).padStart(2, '0');
          const hours = String(date.getHours()).padStart(2, '0');
          const minutes = String(date.getMinutes()).padStart(2, '0');
          const seconds = String(date.getSeconds()).padStart(2, '0');
          return `${year}-${month}-${day} ${hours}:${minutes}:${seconds}`;
        },
        stripAdditionalContainer: function(template){
          if (!template || !Array.isArray(template.items)) {
            return;
          }
          const idx = template.items.findIndex(item => item && item.key == 'additional_container');
          if (idx !== -1) {
            template.items.splice(idx, 1);
          }
        },
        init_template: function(){
          let user_template = this.$store.state.user_template;

          if (!this.TemplateSupportsAdditionalFields) {
            this.stripAdditionalContainer(user_template);
            this.stripAdditionalContainer(this.$store.state.core_template);
            return;
          }

          if (!user_template || !Array.isArray(user_template.items)) {
            return;
          }

          let additional_container = user_template.items.find(item => item.key == 'additional_container');

          if (!additional_container) {
            user_template.items.push({
              "key": "additional_container",
              "title": "Additional Fields",
              "type": "section_container",
              "items": []
            });
          }

        },
        init_tree: function() {
          this.$store.state.core_tree_items = this.$store.state.core_template.items;
          this.$store.state.user_tree_items = this.$store.state.user_template.items;
          
          // Set root node as active by default
          this.$nextTick(() => {
            const rootNode = {
              key: 'template_root',
              title: this.TemplateDataType ? (this.TemplateDataType.charAt(0).toUpperCase() + this.TemplateDataType.slice(1).replace(/-/g, ' ')) : 'Template',
              type: 'template_root',
              isVirtual: true,
              items: []
            };
            store.commit('activeNode', rootNode);
            this.tree_active_items = ['template_root'];
            this.initiallyOpen = ['template_root'];
          });
        },
        updateInitiallyOpen: function (e){
          this.initiallyOpen=e;
        },
        delete_tree_item: function(tree, item_key) {
          tree.forEach((item, idx) => {
            if (item.items) {
              this.delete_tree_item(item.items, item_key);
            }
            // Also check props for array/nested_array nodes
            if ((item.type === 'array' || item.type === 'nested_array') && item.props) {
              item.props.forEach((prop, propIdx) => {
                const propKey = prop.prop_key || prop.key;
                if (propKey === item_key) {
                  Vue.delete(item.props, propIdx);
                }
                // Recursively check nested props
                if (prop.props) {
                  this.delete_tree_item([{ items: prop.props }], item_key);
                }
              });
            }
            if (item.key == item_key || (item.prop_key && item.prop_key == item_key)) {
              Vue.delete(tree, idx);
            }
          });
        },
        EnumUpdate: function(e) {
          if (!this.ActiveNode.enum) {
            this.$set(this.ActiveNode, "enum", [{}]);
          }
        },
        EnumListUpdate: function(e) {
          if (!this.ActiveNode.enum) {
            this.$set(this.ActiveNode, "enum", []);
          }
        },
        DefaultUpdate: function(e) {
          if (!this.ActiveNode.default) {
            this.$set(this.ActiveNode, "default", [{}]);
          }
        },
        RulesUpdate: function(e) {
          this.$set(this.ActiveNode, "rules", e);
        },
        removeField: function() {
          const nodeKey = this.ActiveNode.key || this.ActiveNode.prop_key;
          if (!nodeKey) return;
          
          // Use ActiveNodeIsProp to check if this is actually a prop (in an array's props array)
          // Just having prop_key doesn't mean it's a prop - it could be a regular field with prop_key set
          if (this.ActiveNodeIsProp) {
            const propKeyToDelete = this.ActiveNode.prop_key || nodeKey;
            const activeNodeKey = this.ActiveNode.key;
            
            // Recursive function to find and delete prop from props arrays
            const deletePropFromProps = (propsArray, vm) => {
              if (!propsArray || !Array.isArray(propsArray)) return false;
              
              // Try to find the prop by multiple methods
              let propIndex = -1;
              
              // First, try direct object reference (most reliable)
              propIndex = propsArray.findIndex(p => p === vm.ActiveNode);
              
              // If not found, try by prop_key
              if (propIndex === -1 && propKeyToDelete) {
                propIndex = propsArray.findIndex(p => {
                  const pKey = p.prop_key || p.key;
                  return pKey === propKeyToDelete;
                });
              }
              
              // If still not found, try by key
              if (propIndex === -1 && activeNodeKey) {
                propIndex = propsArray.findIndex(p => {
                  const pKey = p.key;
                  return pKey === activeNodeKey;
                });
              }
              
              // If still not found, try by matching both key and prop_key parts
              if (propIndex === -1 && propKeyToDelete && propKeyToDelete.includes('.')) {
                const keyPart = propKeyToDelete.split('.').pop();
                propIndex = propsArray.findIndex(p => {
                  return (p.key === keyPart) || (p.key === activeNodeKey);
                });
              }
              
              if (propIndex !== -1) {
                Vue.delete(propsArray, propIndex);
                vm.ActiveNode = {};
                vm.tree_active_items = [];
                return true;
              }
              
              // Recursively check nested props
              for (let prop of propsArray) {
                if (prop.props && Array.isArray(prop.props)) {
                  if (deletePropFromProps(prop.props, vm)) {
                    return true;
                  }
                }
              }
              
              return false;
            };
            
            // Recursive function to search through tree items
            const searchAndDelete = (items, vm) => {
              if (!items || !Array.isArray(items)) return false;
              
              for (let item of items) {
                // Check if this item is an array/nested_array with props
                if ((item.type === 'array' || item.type === 'nested_array') && item.props && Array.isArray(item.props)) {
                  if (deletePropFromProps(item.props, vm)) {
                    return true;
                  }
                }
                
                // Continue searching in items
                if (item.items && Array.isArray(item.items)) {
                  if (searchAndDelete(item.items, vm)) {
                    return true;
                  }
                }
              }
              
              return false;
            };
            
            // Start search with reference to this
            const deleted = searchAndDelete(this.UserTreeItems, this);
            
            // If prop deletion failed, fall back to regular deletion
            // This handles cases where a field has prop_key but isn't actually in a props array
            if (!deleted) {
              this.delete_tree_item(this.UserTreeItems, nodeKey);
              this.ActiveNode = {};
              this.tree_active_items = [];
            }
          } else {
            // Regular field deletion
            this.delete_tree_item(this.UserTreeItems, nodeKey);
            this.ActiveNode = {};
            this.tree_active_items = [];
          }
        },
        // Find parent array node that contains a prop
        findParentArrayNode: function(tree, propKey) {
          if (!tree || !Array.isArray(tree)) {
            return null;
          }
          
          for (let item of tree) {
            // Check if this item is an array/nested_array with props
            if ((item.type === 'array' || item.type === 'nested_array') && item.props && Array.isArray(item.props)) {
              // Check if prop is directly in this array's props
              const found = item.props.find(p => {
                const pKey = p.prop_key || p.key;
                return pKey === propKey;
              });
              if (found) {
                return item;
              }
              
              // Check nested props recursively
              for (let prop of item.props) {
                if (prop.props && Array.isArray(prop.props)) {
                  const nestedResult = this.findParentArrayNode(prop.props.map(p => ({ 
                    type: 'nested_array', 
                    props: [p] 
                  })), propKey);
                  if (nestedResult) {
                    // Return the parent array that contains this nested prop
                    return item;
                  }
                }
              }
            }
            
            // Recursively search in items
            if (item.items && Array.isArray(item.items)) {
              const result = this.findParentArrayNode(item.items, propKey);
              if (result) return result;
            }
          }
          return null;
        },
        cutField: function() {
          const nodeKey = this.ActiveNode.key || this.ActiveNode.prop_key;
          if (!nodeKey) return;
          
          let active_container_key = this.getNodeContainerKey(this.UserTreeItems, nodeKey);

          //unselect cut field
          for (i = 0; i < this.cut_fields.length; i++) {
            if (active_container_key == this.cut_fields[i].container) {
              const cutNodeKey = this.cut_fields[i].node.key || this.cut_fields[i].node.prop_key;
              if (cutNodeKey == nodeKey) {
                this.cut_fields.splice(i, 1);
                return;
              }
            }
          }

          this.cut_fields.push({
            "node": this.ActiveNode,
            "container": active_container_key,
            "isProp": !!this.ActiveNode.prop_key
          });
          //this.removeField();
        },
        pasteField: function() {
          if (this.cut_fields.length < 1) {
            return false;
          }

          if (this.isItemContainer(this.ActiveCoreNode)) {
            return false;
          }

          const activeNodeKey = this.ActiveNode.key || this.ActiveNode.prop_key;
          let active_container_key = this.getNodeContainerKey(this.UserTreeItems, activeNodeKey);

          for (i = 0; i < this.cut_fields.length; i++) {
            if (active_container_key == this.cut_fields[i].container) {
              const cutNodeKey = this.cut_fields[i].node.key || this.cut_fields[i].node.prop_key;
              
              //remove existing item
              this.delete_tree_item(this.UserTreeItems, cutNodeKey);
              
              // If pasting into an array/nested_array and the cut item is a prop, add to props
              if ((this.ActiveNode.type === 'array' || this.ActiveNode.type === 'nested_array') && this.cut_fields[i].isProp) {
                if (!this.ActiveNode.props) {
                  this.$set(this.ActiveNode, "props", []);
                }
                this.ActiveNode.props.push(this.cut_fields[i].node);
              } else {
                // Regular paste to items
                if (!this.ActiveNode.items) {
                  this.$set(this.ActiveNode, "items", []);
                }
                this.ActiveNode.items.push(this.cut_fields[i].node);
              }
            }
          }

          this.cut_fields = [];
          store.commit('activeCoreNode', {});
        },
        //check if an item is selected for cut/paste        
        isItemCut: function(item) {
          const itemKey = item.key || item.prop_key;
          if (!itemKey) return false;
          
          let active_container_key = this.getNodeContainerKey(this.UserTreeItems, itemKey);

          for (i = 0; i < this.cut_fields.length; i++) {
            if (active_container_key == this.cut_fields[i].container) {
              const cutNodeKey = this.cut_fields[i].node.key || this.cut_fields[i].node.prop_key;
              if (itemKey == cutNodeKey) {
                return true;
              }
            }
          }
          return false;
        },
        isItemContainer: function(item) {
          if (item.type == 'section' || item.type == 'section_container' || item.type == 'nested_array_' || item.type == 'template_root' || item.type == 'template_description') {
            return true;
          }
          return false;
        },
        isControlField: function(field_type) {
          let field_types = ["text", "string", "integer", "textarea", "dropdown", "date", "boolean", "simple_array"];
          return field_types.includes(field_type);
        },
        addField: function() {
          if (!this.ActiveCoreNode.key) {
            return false;
          }

          if (this.isItemContainer(this.ActiveCoreNode)) {
            return false;
          }

          if (this.isItemInUse(this.ActiveCoreNode.key)) {
            return false;
          }

          if (this.checkNodeKeyExists(this.ActiveNode, this.ActiveCoreNode.key) == true) {
            return false;
          }

          if (!this.ActiveNode.items) {
            this.$set(this.ActiveNode, "items", []);
          }

          this.ActiveNode.items.push(this.ActiveCoreNode);
          store.commit('activeCoreNode', {});
        },
        addSection: function() {
          if (!this.ActiveNode.key == 'section_container') {
            return false;
          }

          let parentNode = this.ActiveNode;
          let new_node_key = parentNode.key + Date.now();
          let new_node={
            "key": new_node_key,
            "title": "Untitled",
            "type": "section",
            "items": [],
            "help_text": ""
          };

          this.$set(parentNode, "items", [
            ...parentNode.items,
            new_node
          ]);
          

          this.ActiveNode = parentNode.items[parentNode.items.length - 1];
          
          // Use $nextTick to wait for Vue to finish updating the tree before activating the new item
          this.$nextTick(() => {
            this.tree_active_items = new Array();
            this.tree_active_items.push(new_node_key);
            this.initiallyOpen.push(new_node_key);
            this.initiallyOpen.push(parentNode.key);
          });
        },
        addSectionContainer: function(container) {
          if (!container || !container.key) {
            return false;
          }
          
          // Check if already in use
          if (this.isItemInUse(container.key)) {
            return false;
          }
          
          // Ensure UserTemplate.items exists
          if (!this.UserTemplate.items) {
            this.$set(this.UserTemplate, "items", []);
          }
          
          // Check if container already exists
          const exists = this.UserTemplate.items.some(item => 
            item && item.key === container.key
          );
          
          if (exists) {
            return false;
          }
          
          // Clone the container to avoid reference issues
          const containerToAdd = JSON.parse(JSON.stringify(container));
          
          // Add to root items array
          this.UserTemplate.items.push(containerToAdd);
          
          // Update tree items to reflect the change
          this.$store.state.user_tree_items = this.UserTemplate.items;
          
          // Activate the newly added container (not the root)
          this.ActiveNode = containerToAdd;
          
          // Use $nextTick to wait for Vue to finish updating the tree
          this.$nextTick(() => {
            this.tree_active_items = new Array();
            this.tree_active_items.push(container.key);
            this.initiallyOpen.push(container.key);
            // Keep root open
            if (this.initiallyOpen.indexOf('template_root') === -1) {
              this.initiallyOpen.push('template_root');
            }
          });
          
          this.markDirty();
          return true;
        },
        buildPathPrefix: function(parentNode){
          if (!parentNode) return null;
          const parentKey = parentNode.prop_key || parentNode.key;
          if (!parentKey) return null;
          const segments = this.getNodePathSegments(this.UserTreeItems, parentKey);
          if (!segments || segments.length === 0) return null;
          // Always include container key (first segment); exclude section/section_container from the rest
          const containerKey = segments[0].key;
          const restSegments = segments.slice(1).filter(function(s){ return s.type !== 'section' && s.type !== 'section_container'; });
          const pathParts = [containerKey].concat(restSegments.map(function(s){ return s.key; }));
          return pathParts.join('.');
        },
        generateNewFieldKey: function() {
          const timestamp = Date.now();

          if (this.TemplateDataType=='admin_meta'){
            const active = this.ActiveNode;
            if (active && (active.type === 'array' || active.type === 'nested_array') && active.key){
              return active.key + ".field_" + timestamp;
            }
            return "field_" + timestamp;
          }

          const pathPrefix = this.buildPathPrefix(this.ActiveNode);

          // If current container is the Additional section, keep the additional.* convention
          if (this.ActiveNodeContainerKey === 'additional_container'){
            const baseKey = "additional.ns:field_" + timestamp;
            return pathPrefix ? `${pathPrefix}.ns:field_${timestamp}` : baseKey;
          }

          const baseKey = `ns:field_${timestamp}`;
          return pathPrefix ? `${pathPrefix}.${baseKey}` : baseKey;
        },
        addAdditionalField: function() {
          if (!this.TemplateSupportsAdditionalFields) {
            return false;
          }
          console.log("addAdditionalField");
          let parentNode = this.ActiveNode;
          if (!parentNode) {
            return false;
          }
          // Do not allow adding fields directly under section_container
          if (parentNode.type === 'section_container') {
            return false;
          }
          const new_node_key = this.generateNewFieldKey();

          console.log("new_node_key", new_node_key);
          console.log("parentNode", parentNode);

          // If parent is array/nested_array, add as prop; otherwise add as child item
          if (parentNode.type === 'array' || parentNode.type === 'nested_array') {
            if (!parentNode.props) {
              this.$set(parentNode, "props", []);
            }
            const propKey = new_node_key;
            const propKeyShort = propKey.split('.').pop();
            parentNode.props.push({
              "key": propKeyShort,
              "prop_key": propKey,
              "title": "Untitled",
              "type": "string",
              "help_text": "",
              "display_type": "text",
              "is_additional": true
            });
            this.ActiveNode = parentNode.props[parentNode.props.length - 1];
          } else {
            if (!parentNode.items) {
              this.$set(parentNode, "items", []);
            }

            parentNode.items.push({
              "key": new_node_key,
              "title": "Untitled",
              "type": "string",            
              "help_text": "",
              "display_type": "text",
              "is_additional": true
            });
            this.ActiveNode = parentNode.items[parentNode.items.length - 1];
          }

          console.log("ActiveNode", this.ActiveNode);

          // Use $nextTick to wait for Vue to finish updating the tree before activating the new item
          this.$nextTick(() => {
            this.tree_active_items = new Array();
            this.tree_active_items.push(new_node_key);

            console.log("tree_active_items", this.tree_active_items);

            this.initiallyOpen.push(new_node_key);
            this.initiallyOpen.push(parentNode.key);

            console.log("initiallyOpen DONE", this.initiallyOpen);
          });

          this.markDirty();
        },
        addAdditionalFieldArray: function() {
          if (!this.TemplateSupportsAdditionalFields) {
            return false;
          }
          let parentNode = this.ActiveNode;
          if (!parentNode) {
            return false;
          }
          // Do not allow adding directly under section_container
          if (parentNode.type === 'section_container') {
            return false;
          }
          const new_node_key = this.generateNewFieldKey();

          // Do not allow adding array props inside a plain array node (only simple fields allowed)
          if (parentNode.type === 'array') {
            return false;
          }

          const newArrayNode = {
            "key": new_node_key,
            "title": "Untitled",
            "type": "array",
            "help_text": "",
            "is_additional": true,
            "props": [                           
            ]
          };

          if (parentNode.type === 'array' || parentNode.type === 'nested_array') {
            if (!parentNode.props) {
              this.$set(parentNode, "props", []);
            }
            newArrayNode.prop_key = new_node_key;
            newArrayNode.key = new_node_key.split('.').pop();
            parentNode.props.push(newArrayNode);
            this.ActiveNode = parentNode.props[parentNode.props.length - 1];
          } else {
            if (!parentNode.items) {
              this.$set(parentNode, "items", []);
            }
            parentNode.items.push(newArrayNode);
            this.ActiveNode = parentNode.items[parentNode.items.length - 1];
          }
          
          // Use $nextTick to wait for Vue to finish updating the tree before activating the new item
          this.$nextTick(() => {
            this.tree_active_items = new Array();
            this.tree_active_items.push(new_node_key);
            this.initiallyOpen.push(new_node_key);
            this.initiallyOpen.push(parentNode.key);
          });

          this.markDirty();

          //this.ActiveNode.items.push(this.ActiveCoreNode);
          //store.commit('activeCoreNode', {});
        },
        addAdditionalFieldNestedArray: function() {
          if (!this.TemplateSupportsAdditionalFields) {
            return false;
          }
          let parentNode = this.ActiveNode;
          if (!parentNode) {
            return false;
          }
          // Do not allow adding directly under section_container
          if (parentNode.type === 'section_container') {
            return false;
          }
          const new_node_key = this.generateNewFieldKey();

          // Do not allow adding nested_array props inside a plain array node (only simple fields allowed)
          if (parentNode.type === 'array') {
            return false;
          }

          const newNestedNode = {
            "key": new_node_key,
            "title": "Untitled",
            "type": "nested_array",            
            "help_text": "",
            "is_additional": true,
            "props": [                           
            ]
          };

          if (parentNode.type === 'array' || parentNode.type === 'nested_array') {
            if (!parentNode.props) {
              this.$set(parentNode, "props", []);
            }
            newNestedNode.prop_key = new_node_key;
            newNestedNode.key = new_node_key.split('.').pop();
            parentNode.props.push(newNestedNode);
            this.ActiveNode = parentNode.props[parentNode.props.length - 1];
          } else {
            if (!parentNode.items) {
              this.$set(parentNode, "items", []);
            }
            parentNode.items.push(newNestedNode);
            this.ActiveNode = parentNode.items[parentNode.items.length - 1];
          }
          
          // Use $nextTick to wait for Vue to finish updating the tree before activating the new item
          this.$nextTick(() => {
            this.tree_active_items = new Array();
            this.tree_active_items.push(new_node_key);
            this.initiallyOpen.push(new_node_key);
            this.initiallyOpen.push(parentNode.key);
          });

          this.markDirty();
        },
        UpdateActiveNodeKey: function(e){
          console.log("UpdateActiveNodeKey START...........");
          console.log("UpdateActiveNodeKey", e);
          const oldKey = this.ActiveNode.key || this.ActiveNode.prop_key;
          this.ActiveNode.key = e;
          // Keep tree selection in sync with key changes to avoid UI errors
          if (Array.isArray(this.tree_active_items)) {
            const idx = this.tree_active_items.indexOf(oldKey);
            if (idx !== -1) {
              this.$set(this.tree_active_items, idx, e);
            }
          }
          if (Array.isArray(this.initiallyOpen) && this.initiallyOpen.indexOf(e) === -1) {
            this.initiallyOpen.push(e);
          }
          console.log("ActiveNode", this.ActiveNode);
          console.log("markDirty");
          this.markDirty();
          console.log("markDirty DONE");
        },
        markDirty: function() {
          // Explicitly mark template as dirty when any field is modified
          this.is_dirty = true;
        },
        getNodeDateFormat: function(node) {
          if (!node) {
            return 'partial';
          }
          var fmt = node.display_options && node.display_options.format;
          if (fmt === 'datetime_iso') {
            return 'datetime';
          }
          if (['partial', 'date', 'year-month', 'year', 'datetime'].indexOf(fmt) !== -1) {
            return fmt;
          }
          return 'partial';
        },
        setNodeDateFormat: function(node, fmt) {
          if (!node) {
            return;
          }
          if (!node.display_options) {
            this.$set(node, 'display_options', {});
          }
          this.$set(node.display_options, 'format', fmt);
          this.markDirty();
        },
        getNodeProps: function(node) {

          if (!node) {
            return [];
          }

          if (node.props) {
            return node.props;
          }

          return [];
        },
        // Find parent node that contains a prop
        findPropParentNode: function(propKey) {
          const matchPropKey = function(node) {
            if (!node) {
              return false;
            }
            const pKey = node.prop_key || node.key;
            return pKey === propKey;
          };

          const searchProps = function(props, container) {
            if (!props || !Array.isArray(props)) {
              return null;
            }
            for (let i = 0; i < props.length; i++) {
              const prop = props[i];
              if (matchPropKey(prop)) {
                return container;
              }
              if (prop.props) {
                const nested = searchProps(prop.props, prop);
                if (nested) {
                  return nested;
                }
              }
            }
            return null;
          };

          const findInTree = (items) => {
            for (let item of items) {
              if ((item.type === 'array' || item.type === 'nested_array') && item.props) {
                const found = searchProps(item.props, item);
                if (found) {
                  return found;
                }
              }
              if (item.items) {
                const result = findInTree(item.items);
                if (result) {
                  return result;
                }
              }
            }
            return null;
          };

          return findInTree(this.UserTreeItems);
        },
        moveUp: function() {
          parentNode = this.findNodeParent(this.UserTemplate, this.ActiveNode.key);
          nodeIdx = this.findNodePosition(parentNode, this.ActiveNode.key);
          if (nodeIdx > 0) {
            this.array_move(parentNode.items, nodeIdx, nodeIdx - 1);
          }
        },
        moveDown: function() {
          parentNode = this.findNodeParent(this.UserTemplate, this.ActiveNode.key);
          nodeIdx = this.findNodePosition(parentNode, this.ActiveNode.key);

          parentNodeItemsCount = parentNode.items.length - 1;

          if (nodeIdx > -1 && nodeIdx < parentNodeItemsCount) {
            this.array_move(parentNode.items, nodeIdx, nodeIdx + 1);
          }
        },
        array_move: function(arr, old_index, new_index) {
          if (new_index >= arr.length) {
            var k = new_index - arr.length + 1;
            while (k--) {
              arr.push(undefined);
            }
          }
          arr.splice(new_index, 0, arr.splice(old_index, 1)[0]);
        },
        findNodePosition: function(node, key) {
          if (!node.items) {
            return false;
          }

          for (index = 0; index < node.items.length; index++) {
            let item = node.items[index];
            if (item.key && item.key == key) {
              return index;
            }
          }

          return -1;
        },
        isItemInUse: function(item_key) {
          // Virtual nodes (root and description) are never "in use" in the traditional sense
          if (item_key === 'template_root' || item_key === 'template_description') {
            return false;
          }
          return _.includes(this.UserTreeUsedKeys, item_key);
        },
        checkNodeKeyExists: function(node, key) {
          let exists = false;
          node.items.forEach(item => {
            if (item.key) {
              if (item.key == key) {
                exists = true;
              }
            }
          });

          return exists;
        },
        findNodeParent: function(tree, node_key) {
          found = '';
          for (var i = 0; i < tree.items.length; i++) {
            let item = tree.items[i];
            if (item.key && item.key == node_key) {
              found = tree;
              return tree;
            }

            if (item.items) {
              result = this.findNodeParent(item, node_key);
              if (result != '') {
                return result;
              }
            }
          }
          return found;
        },
        findTemplateNodeByKey: function(items, targetKey, ancestors) {
          if (!items || !Array.isArray(items) || !targetKey) {
            return null;
          }
          ancestors = ancestors || [];

          for (let i = 0; i < items.length; i++) {
            const item = items[i];
            const itemKey = item.key || item.prop_key;
            if (itemKey === targetKey) {
              return {
                node: item,
                tree_key: itemKey,
                parent_key: ancestors.length ? ancestors[ancestors.length - 1] : null,
                ancestor_keys: ancestors.slice(),
                is_prop: false
              };
            }

            if ((item.type === 'array' || item.type === 'nested_array' || item.type === 'section') && item.props && Array.isArray(item.props)) {
              const propHit = this.findTemplatePropByKey(item.props, item.key, ancestors, targetKey);
              if (propHit) {
                return propHit;
              }
            }

            if (item.items) {
              const nextAncestors = itemKey ? ancestors.concat([itemKey]) : ancestors;
              const nested = this.findTemplateNodeByKey(item.items, targetKey, nextAncestors);
              if (nested) {
                return nested;
              }
            }
          }

          return null;
        },
        findTemplatePropByKey: function(props, parentKey, ancestors, targetKey) {
          if (!props || !Array.isArray(props)) {
            return null;
          }

          for (let p = 0; p < props.length; p++) {
            const prop = props[p];
            if (!prop) {
              continue;
            }
            const propKey = prop.prop_key || (parentKey && prop.key ? (parentKey + '.' + prop.key) : prop.key);
            if (propKey === targetKey || prop.key === targetKey) {
              return {
                node: prop,
                tree_key: prop.key || propKey,
                parent_key: parentKey,
                ancestor_keys: ancestors.concat(parentKey ? [parentKey] : []),
                is_prop: true
              };
            }

            if (prop.props && Array.isArray(prop.props)) {
              const nestedProp = this.findTemplatePropByKey(
                prop.props,
                parentKey,
                ancestors,
                targetKey
              );
              if (nestedProp) {
                return nestedProp;
              }
            }

            if (prop.items && Array.isArray(prop.items)) {
              const nestedItem = this.findTemplateNodeByKey(prop.items, targetKey, ancestors);
              if (nestedItem) {
                return nestedItem;
              }
            }
          }

          return null;
        },
        selectTemplateNodeByKey: function(selectKey) {
          if (!selectKey) {
            return false;
          }

          const found = this.findTemplateNodeByKey(this.UserTreeItems, selectKey);
          if (!found || !found.node) {
            return false;
          }

          if (found.is_prop) {
            found.node.isProp = true;
          }

          store.commit('activeNode', found.node);
          this.tree_active_items = [found.tree_key];

          if (!Array.isArray(this.initiallyOpen)) {
            this.initiallyOpen = [];
          }
          // Ensure root + all ancestors are expanded so the node is visible
          ['template_root'].concat(found.ancestor_keys || []).concat([found.parent_key, found.tree_key]).forEach((k) => {
            if (k && this.initiallyOpen.indexOf(k) === -1) {
              this.initiallyOpen.push(k);
            }
          });

          this.setDeepLinkKeyInUrl(
            found.is_prop
              ? (found.node.prop_key || selectKey)
              : (found.node.key || selectKey)
          );

          return true;
        },
        collectDirectFieldsUnderSectionContainer: function(items, issues) {
          if (!items || !Array.isArray(items)) {
            return;
          }

          const structural = {
            section: true,
            section_container: true
          };

          for (let i = 0; i < items.length; i++) {
            const item = items[i];
            if (!item) {
              continue;
            }

            if (item.type === 'section_container' && item.items && Array.isArray(item.items)) {
              for (let j = 0; j < item.items.length; j++) {
                const child = item.items[j];
                if (!child) {
                  continue;
                }
                if (!child.type || !structural[child.type]) {
                  issues.push({
                    container_key: item.key,
                    container_title: item.title || item.key,
                    field_key: child.key,
                    field_title: child.title || child.key,
                    select_key: child.key || child.prop_key,
                    message: this.$t('field_directly_under_section_container_message')
                  });
                }
              }
              this.collectDirectFieldsUnderSectionContainer(item.items, issues);
            } else if (item.items && Array.isArray(item.items)) {
              this.collectDirectFieldsUnderSectionContainer(item.items, issues);
            }
          }
        },
        collectInvalidTemplateKeys: function(items, issues, seenKeys) {
          if (!items || !Array.isArray(items)) {
            return;
          }

          const structural = {
            section: true,
            section_container: true,
            template_root: true,
            template_description: true
          };
          const schemaKeys = this.$store.state.schema_field_keys || [];
          const keyAliases = this.$store.state.schema_key_aliases || {};
          const schemaLoaded = this.$store.state.schema_fields_loaded;
          const isCustomType = this.user_template_info && this.user_template_info.data_type === 'custom';
          const checkSchema = schemaLoaded && schemaKeys.length > 0 && !isCustomType;

          for (let i = 0; i < items.length; i++) {
            const item = items[i];
            if (!item || !item.key) {
              continue;
            }

            const key = item.key;
            const isStructural = !!(item.type && structural[item.type]);
            const errors = [];

            if (!isStructural && !isUiOnlyTemplateSectionNode(item)) {
              if (!templateKeyHasValidSegments(key)) {
                errors.push(this.$t('key_can_only_contain_letters_numbers_and_underscores'));
              }
              if (seenKeys[key]) {
                errors.push(this.$t('key_already_exists'));
              }
              if (
                checkSchema &&
                !isExtensionTemplateNode(item) &&
                !isAdditionalTemplateKey(key) &&
                !isAcceptedSchemaKey(key, schemaKeys, keyAliases)
              ) {
                errors.push(this.$t('key_unknown_schema_path'));
              }
            }

            seenKeys[key] = true;

            if (errors.length > 0) {
              issues.push({
                key: key,
                select_key: key,
                title: item.title || key,
                message: errors[0],
                prop_key: null,
                issue_type: 'invalid_key'
              });
            }

            if ((item.type === 'array' || item.type === 'nested_array') && item.props && Array.isArray(item.props)) {
              const arrayParentKey = item.prop_key || item.key;
              const userTree = this.UserTreeItems || [];
              const vm = this;

              const collectPropIssues = function(prop, arrayParent) {
                if (!prop || !prop.key) {
                  return;
                }
                if (isUiOnlyTemplateSectionNode(prop)) {
                  if (prop.props && Array.isArray(prop.props)) {
                    prop.props.forEach(function(child) {
                      collectPropIssues(child, arrayParent);
                    });
                  }
                  return;
                }

                const displayKey = resolveTemplatePropSchemaPath(prop, userTree, schemaKeys, keyAliases)
                  || prop.prop_key
                  || prop.key;
                const propErrors = [];

                if (!templateKeyHasValidSegments(prop.key)) {
                  propErrors.push(vm.$t('key_can_only_contain_letters_numbers_and_underscores'));
                }
                if (
                  checkSchema &&
                  !isExtensionTemplateNode(prop) &&
                  !isExtensionTemplateNode(item) &&
                  !isAdditionalTemplateKey(displayKey) &&
                  !isAdditionalTemplateKey(key) &&
                  !isTemplateFieldAcceptedBySchema(prop, userTree, schemaKeys, keyAliases)
                ) {
                  propErrors.push(vm.$t('key_unknown_schema_path'));
                }

                if (propErrors.length > 0) {
                  issues.push({
                    key: displayKey,
                    select_key: prop.prop_key || prop.key || displayKey,
                    title: prop.title || displayKey,
                    message: propErrors[0],
                    prop_key: prop.prop_key || displayKey,
                    issue_type: 'invalid_key'
                  });
                }

                if (prop.props && Array.isArray(prop.props)) {
                  prop.props.forEach(function(child) {
                    collectPropIssues(child, arrayParent);
                  });
                }
              };

              for (let p = 0; p < item.props.length; p++) {
                collectPropIssues(item.props[p], arrayParentKey);
              }
            }

            if (item.items) {
              this.collectInvalidTemplateKeys(item.items, issues, seenKeys);
            }
          }
        },
        getNodePath: function(arr, name) {
          if (!arr || !name) {
            return false;
          }

          for (let item of arr) {
            const itemKey = item.key || item.prop_key;
            if (!itemKey) continue;
            
            if (itemKey === name) return `/${itemKey}`;
            
            if (item.items) {
              const child = this.getNodePath(item.items, name);
              if (child) return `/${itemKey}${child}`
            }
            
            // Also check props for array/nested_array
            if ((item.type === 'array' || item.type === 'nested_array') && item.props && Array.isArray(item.props)) {
              for (let prop of item.props) {
                const propKey = prop.prop_key || prop.key;
                if (!propKey) continue;
                
                if (propKey === name) return `/${itemKey}/${propKey}`;
                
                if (prop.props && Array.isArray(prop.props)) {
                  const child = this.getNodePath(prop.props.map(p => ({ ...p, key: p.prop_key || p.key })), name);
                  if (child) return `/${itemKey}${child}`
                }
              }
            }
          }
          return false;
        },
        // Returns array of { key, type } from root to the node (for path prefix building).
        getNodePathSegments: function(arr, name, pathSoFar) {
          if (!arr || !name) return false;
          pathSoFar = pathSoFar || [];
          for (let item of arr) {
            const itemKey = item.key || item.prop_key;
            if (!itemKey) continue;
            const seg = { key: itemKey, type: item.type || 'unknown' };
            if (itemKey === name) return pathSoFar.concat([seg]);
            if (item.items) {
              const child = this.getNodePathSegments(item.items, name, pathSoFar.concat([seg]));
              if (child) return child;
            }
            if ((item.type === 'array' || item.type === 'nested_array') && item.props && Array.isArray(item.props)) {
              for (let prop of item.props) {
                const propKey = prop.prop_key || prop.key;
                if (!propKey) continue;
                const pSeg = { key: propKey, type: (prop.type || 'unknown') };
                if (propKey === name) return pathSoFar.concat([seg, pSeg]);
                if (prop.props && Array.isArray(prop.props)) {
                  const child = this.getNodePathSegments(prop.props.map(p => ({ ...p, key: p.prop_key || p.key })), name, pathSoFar.concat([seg, pSeg]));
                  if (child) return child;
                }
              }
            }
          }
          return false;
        },
        getNodeContainerKey: function(tree, node_key) {
          if (!node_key) return null;
          let el_path = this.getNodePath(tree, node_key);
          if (!el_path || typeof el_path !== 'string') {
            return null;
          }
          const parts = el_path.split("/").filter(p => p); // Filter out empty strings
          return parts.length > 0 ? parts[0] : null;
        },
        saveTemplate: function() {
          if (!this.isEditable) {
            alert(this.$t("read_only") + " - " + this.$t("no_edit_permission"));
            return;
          }
          
          vm = this;
          let url = CI.base_url + '/api/templates/update/' + this.user_template_info.uid;

          // Sync UserTreeItems back to UserTemplate.items before saving
          // This ensures all changes made to the tree are saved
          // Note: Root and description nodes are virtual and not saved
          this.$store.state.user_template.items = this.UserTreeItems;

          formData = this.user_template_info;
          formData.template = this.UserTemplate;

          axios.post(url,
              formData, {
                /*headers: {
                    'Content-Type': 'multipart/form-data'
                }*/
              }
            ).then(function(response) {
              //window.location.href = CI.base_url + '/editor/templates';
              alert(vm.$t("changes_saved"));
              vm.is_dirty = false;
              vm.loadSchemaAlignment();
            })
            .catch(function(response) {
              vm.errors = response;
              alert(vm.$t("failed_to_save"), response);
            });
        },
        // same icons as the tree
        setTreeWidth: function(width) {
          this.treeWidth = Math.round(Math.min(this.treeWidthMax, Math.max(this.treeWidthMin, width)));
          try {
            localStorage.setItem('tm_tree_width', String(this.treeWidth));
          } catch (e) {}
        },
        startTreeResize: function(event) {
          const vm = this;
          const startX = event.clientX;
          const startWidth = this.treeWidth;
          document.body.classList.add('tm-resizing');
          const move = function(e) {
            vm.setTreeWidth(startWidth + e.clientX - startX);
          };
          const up = function() {
            document.body.classList.remove('tm-resizing');
            window.removeEventListener('mousemove', move);
            window.removeEventListener('mouseup', up);
          };
          window.addEventListener('mousemove', move);
          window.addEventListener('mouseup', up);
        },
        nodeTypeIcon: function(node) {
          const icons = {
            section_container: 'mdi-dresser',
            section: 'mdi-folder',
            nested_array: 'mdi-file-tree',
            array: 'mdi-folder-table'
          };
          if (node && icons[node.type]) {
            return icons[node.type];
          }
          return node && node.isProp ? 'mdi-file-document-outline' : 'mdi-note-text-outline';
        },
        copyTemplateUid: function() {
          const uid = this.user_template_info.uid;
          if (navigator.clipboard) {
            navigator.clipboard.writeText(uid);
          }
        },
        duplicateTemplate: async function() {
          this.duplicating = true;
          try {
            const response = await axios.post(CI.base_url + '/api/templates/duplicate/' + this.user_template_info.uid, {});
            const copy = response.data && response.data.template;
            if (copy && copy.uid) {
              window.location.href = CI.base_url + '/templates/edit/' + copy.uid;
              return;
            }
          } catch (error) {
            this.$alert(this.templateErrorText(error), {color: 'error'});
          }
          this.duplicating = false;
        },
        loadOverview: function() {
          this.loadOverviewPeople();
          this.loadOverviewRevisions();
        },
        loadOverviewPeople: async function() {
          if (!this.isEditable) {
            return;
          }
          const uid = this.user_template_info.uid;
          const url = this.user_template_info.data_type === 'admin_meta'
            ? '/api/admin-metadata/acl/' + uid
            : '/api/templates/share/' + uid;
          try {
            const response = await axios.get(CI.site_url + url);
            this.overview_people = (response.data && response.data.users) || [];
          } catch (error) {
            this.overview_people = [];
          }
        },
        loadOverviewRevisions: async function() {
          if (!this.isEditable) {
            return;
          }
          try {
            const response = await axios.get(CI.site_url + '/api/templates/revisions/' + this.user_template_info.uid, {params: {limit: 5, offset: 0}});
            const data = (response.data && response.data.data) || {};
            this.overview_revisions = data.history || [];
            this.overview_revisions_total = parseInt(data.total, 10) || 0;
          } catch (error) {
            this.overview_revisions = [];
          }
        },
        personInitials: function(name) {
          return userInitials({display_name: name || '?'});
        },
        roleLabel: function(permission) {
          const labels = {view: 'role_viewer', edit: 'role_editor', admin: 'role_admin'};
          return labels[permission] ? this.$t(labels[permission]) : permission;
        },
        revisionDateLabel: function(date) {
          return shortDate(moment(date), this.$t.bind(this));
        },
        revisionDateTitle: function(date) {
          return moment(date).format('LLL');
        },
        selectTemplateDescription: function() {
          const root = (this.UserTreeItemsWithRoot || [])[0];
          const node = root && (root.items || []).find(item => item.type === 'template_description');
          if (node) {
            store.commit('activeNode', node);
            this.tree_active_items = ['template_description'];
          }
        },
        templateErrorText: function(error) {
          const data = error && error.response && error.response.data;
          if (data && (data.message || data.error)) {
            return data.message || data.error;
          }
          if (typeof data === 'string' && data) {
            return data;
          }
          return (error && error.message) || this.$t('failed');
        },
        openTemplatePage: function(path) {
          window.open(CI.site_url + path + this.user_template_info.uid);
        },
        makeDefaultTemplate: async function() {
          const info = this.user_template_info;
          try {
            await axios.post(CI.site_url + '/api/templates/default/' + info.data_type + '/' + info.uid, {});
            info.default = true;
            EventBus.$emit('onSuccess', this.$t('template_default_set', {type: this.templateTypeName, name: info.name}));
          } catch (error) {
            this.$alert(this.templateErrorText(error), {color: 'error'});
          }
        },
        // UID change and delete leave this page: unsaved changes would be lost
        hasUnsavedChanges: function() {
          if (this.is_dirty) {
            this.$alert(this.$t('save_changes_first'), {color: 'info'});
            return true;
          }
          return false;
        },
        changeTemplateUid: function() {
          if (!this.hasUnsavedChanges()) {
            this.dialog_uuid = true;
          }
        },
        onUidChanged: function(uid) {
          if (uid && uid !== true) {
            window.location.href = CI.site_url + '/templates/edit/' + encodeURIComponent(uid);
          }
        },
        deleteTemplate: async function() {
          if (this.hasUnsavedChanges()) {
            return;
          }
          const info = this.user_template_info;
          const projects = info.project_count || 0;
          const versions = info.version_count || 0;
          if (projects + versions > 0) {
            const used = projects === 1 ? this.$t('template_projects_one') : this.$t('template_projects', {count: projects.toLocaleString()});
            const text = versions
              ? this.$t('template_in_use_versions', {name: info.name, projects: used, count: versions.toLocaleString()})
              : this.$t('template_in_use', {name: info.name, projects: used});
            this.$alert(text, {title: this.$t('template_cannot_delete'), color: 'info'});
            return;
          }
          const ok = await PageConfirm.ask({
            title: this.$t('delete_template_title'),
            message: this.$t('delete_template_message', {name: info.name}),
            confirmLabel: this.$t('delete'),
            danger: true
          });
          if (!ok) {
            return;
          }
          try {
            await axios.post(CI.site_url + '/api/templates/delete/' + info.uid, {});
            window.location.href = CI.site_url + '/templates';
          } catch (error) {
            this.$alert(this.templateErrorText(error), {color: 'error'});
          }
        },
        cancelTemplate: function() {
          window.location.href = CI.base_url + '/editor/templates';
        },
        coreTemplatePartsHelpText: function(element) {
          if (element && element.help_text) {
            return element.help_text;
          }
          return '';
        },
        isEditorProjectModuleVisible: function(module) {
          if (!module || !module.id) {
            return true;
          }
          const template = this.UserTemplate;
          if (!template) {
            return true;
          }
          const mods = template.editor_modules;
          if (!mods || !mods[module.id] || typeof mods[module.id] !== 'object') {
            return true;
          }
          return mods[module.id].show_in_editor !== false;
        },
        setEditorProjectModuleVisible: function(module, visible) {
          if (!module || !module.id || !this.isEditable) {
            return;
          }
          const template = this.UserTemplate;
          if (!template) {
            return;
          }

          if (!template.editor_modules) {
            this.$set(template, 'editor_modules', {});
          }
          if (visible) {
            if (template.editor_modules[module.id]) {
              this.$delete(template.editor_modules[module.id], 'show_in_editor');
              if (Object.keys(template.editor_modules[module.id]).length === 0) {
                this.$delete(template.editor_modules, module.id);
              }
            }
            if (template.editor_modules && Object.keys(template.editor_modules).length === 0) {
              this.$delete(template, 'editor_modules');
            }
          } else {
            this.$set(template.editor_modules, module.id, { show_in_editor: false });
          }
          this.markDirty();
        },
        editorProjectModuleLabel: function(module) {
          if (module && module.label_key) {
            const t = this.$t(module.label_key);
            if (t && t !== module.label_key) {
              return t;
            }
          }
          return module && module.id ? module.id : '';
        },
        filterTreeItems: function(items, searchQuery) {
          if (!items || !Array.isArray(items)) {
            return [];
          }
          
          return items.filter(item => {
            // Check if current item matches search query
            const titleMatch = item.title && item.title.toLowerCase().includes(searchQuery);
            const keyMatch = item.key && item.key.toLowerCase().includes(searchQuery);
            const helpTextMatch = item.help_text && item.help_text.toLowerCase().includes(searchQuery);
            
            // If current item matches, include it
            if (titleMatch || keyMatch || helpTextMatch) {
              return true;
            }
            
            // If item has children, recursively check them
            if (item.items && item.items.length > 0) {
              const filteredChildren = this.filterTreeItems(item.items, searchQuery);
              if (filteredChildren.length > 0) {
                // Return item with filtered children
                return {
                  ...item,
                  items: filteredChildren
                };
              }
            }
            
            return false;
          }).map(item => {
            // If item has children and doesn't match directly, but has matching children
            if (item.items && item.items.length > 0) {
              const filteredChildren = this.filterTreeItems(item.items, searchQuery);
              if (filteredChildren.length > 0) {
                return {
                  ...item,
                  _originalItem: item._originalItem || item,
                  items: filteredChildren
                };
              }
            }
            return item;
          });
        },
        expandAllForSearch: function() {
          // Collect all keys that should be expanded
          const keysToExpand = [];
          this.collectAllKeys(this.filteredUserTreeItems, keysToExpand);
          this.initiallyOpen = keysToExpand;
        },
        collectAllKeys: function(items, keyArray) {
          if (!items || !Array.isArray(items)) {
            return;
          }
          
          items.forEach(item => {
            if (item.key) {
              keyArray.push(item.key);
            }
            if (item.items && item.items.length > 0) {
              this.collectAllKeys(item.items, keyArray);
            }
          });
        }
      },
      watch: {
        // the overview shows people and recent changes: refresh after the dialogs close
        dialog_share: function(open) {
          if (!open) {
            this.loadOverviewPeople();
          }
        },
        dialog_revisions: function(open) {
          if (!open) {
            this.loadOverviewRevisions();
          }
        },
        activeNodeDeepLinkKey: function(newKey, oldKey) {
          if (!this.deep_link_ready || newKey === oldKey) {
            return;
          }
          this.setDeepLinkKeyInUrl(newKey);
        },
        treeSearchQuery: function(newQuery) {
          if (newQuery && newQuery.length > 0) {
            // Auto-expand all items when searching to show results
            this.expandAllForSearch();
          } else {
            // Reset to original state when clearing search
            this.initiallyOpen = [];
          }
        },
        user_template_info: {
          deep: true,
          handler(val, oldVal) {
            // Don't mark as dirty during initialization
            if (!oldVal || JSON.stringify(oldVal) == '{}' || Object.keys(oldVal).length === 0) {
              this.is_dirty = false;
              return;
            }
            this.is_dirty = true;
          }
        },
        UserTemplate: 
         {            
            deep:true,
            immediate: false,
            handler(val, oldVal){
              // Don't mark as dirty during initialization or if oldVal is undefined/null/empty
              if (!oldVal || !oldVal.items) {
                return;
              }
              
              // Mark as dirty when UserTemplate changes (including nested property changes)
              this.is_dirty=true;   
             }
         },
        UserTemplateClone: 
         {            
            deep:true,
            immediate: false,
            handler(val, oldVal){
              // Don't mark as dirty during initialization or if oldVal is undefined/null/empty
              if (!oldVal || JSON.stringify(oldVal) == '{}' || (typeof oldVal === 'object' && Object.keys(oldVal).length === 0)) {
                this.is_dirty=false;
                return;
              }
              
              this.is_dirty=true;   
             }
         }

      },
      computed: {
        isReadOnlyTemplate: function() {
          if (!this.user_template_info) {
            return false;
          }
          if (this.user_template_info.template_type === 'core') {
            return true;
          }
          if (this.user_template_info.template_type === 'generated') {
            return true;
          }
          return !!this.user_template_info.is_generated;
        },
        isEditable: function() {
          return !this.isReadOnlyTemplate && this.user_has_edit_access;
        },
        templateKind: function() {
          if (this.user_template_info.template_type === 'core') {
            return 'core';
          }
          return this.isReadOnlyTemplate ? 'generated' : 'custom';
        },
        isOverview: function() {
          return !!(this.ActiveNode && this.ActiveNode.type === 'template_root');
        },
        // counts for the overview: groups, sections, fields (arrays count once), custom fields
        templateStats: function() {
          const stats = {containers: 0, sections: 0, fields: 0, custom: 0};
          const walk = function(items) {
            (items || []).forEach(function(item) {
              if (!item || typeof item !== 'object') {
                return;
              }
              if (item.type === 'section_container') {
                stats.containers++;
              } else if (item.type === 'section') {
                stats.sections++;
              } else {
                stats.fields++;
                if (isExtensionTemplateNode(item) || isAdditionalTemplateKey(item.key)) {
                  stats.custom++;
                }
              }
              if (item.type === 'section_container' || item.type === 'section') {
                walk(item.items);
              }
            });
          };
          walk(this.UserTemplate && this.UserTemplate.items);
          return stats;
        },
        templateIssueCount: function() {
          return (this.MissingSectionContainers || []).length
            + (this.FieldsDirectlyUnderSectionContainer || []).length
            + (this.TemplateValidationIssues || []).length;
        },
        templateUsageLabel: function() {
          const count = this.user_template_info.project_count || 0;
          if (!count) {
            return this.$t('template_not_used');
          }
          return count === 1 ? this.$t('template_projects_one') : this.$t('template_projects', {count: count.toLocaleString()});
        },
        templateTypeName: function() {
          const type = this.user_template_info.data_type;
          return type && this.$te(type) ? this.$t(type) : type;
        },
        canSetDefaultTemplate: function() {
          const user = CI.user_info || {};
          return !!(user.is_admin || user.can_template_admin);
        },
        // delete: admins, template admins and the owner (same as the templates list)
        canDeleteTemplate: function() {
          const user = CI.user_info || {};
          if (user.is_admin || user.can_template_admin) {
            return true;
          }
          return !!user.user_id && parseInt(user.user_id, 10) === parseInt(this.user_template_info.owner_id, 10);
        },
        readOnlyMessage: function() {
          if (this.templateKind === 'core') {
            return this.$t('template_core_read_only');
          }
          if (this.templateKind === 'generated') {
            return this.$t('template_generated_read_only');
          }
          return this.$t('template_no_edit_access');
        },
        canMoveActiveNode: function() {
          return !!(this.ActiveNode && this.ActiveNode.type && this.ActiveNode.key && !this.ActiveNodeIsRoot && !this.ActiveNodeIsDescription);
        },
        // custom (additional) fields: not allowed directly under a section container
        showCustomField: function() {
          const node = this.ActiveNode;
          return this.TemplateSupportsAdditionalFields && (!node || !node.is_custom)
            && ((node && (node.type == 'section' || node.type == 'array' || node.type == 'nested_array')) || this.TemplateIsAdminMeta || this.TemplateIsCustom);
        },
        canAddCustomField: function() {
          const node = this.ActiveNode;
          return !!(node && (node.type == 'section' || node.type == 'array' || node.type == 'nested_array'));
        },
        showCustomArrayField: function() {
          const node = this.ActiveNode;
          return this.TemplateSupportsAdditionalFields && (!node || !node.is_custom)
            && ((node && (node.type == 'section' || node.type == 'nested_array')) || (this.TemplateIsCustom && node && node.type != 'array'));
        },
        canAddCustomArrayField: function() {
          const node = this.ActiveNode;
          return !!(node && node.type != 'array' && (node.type == 'section' || node.type == 'nested_array'));
        },
        showCustomFieldMenu: function() {
          return this.showCustomField || this.showCustomArrayField;
        },
        activeNodeDeepLinkKey() {
          return this.getActiveNodeDeepLinkKey(this.ActiveNode);
        },
        TemplateIsAdminMeta(){
          return this.user_template_info.data_type=='admin_meta';
        },
        TemplateIsCustom(){
          return this.user_template_info.data_type=='custom';
        },
        TemplateDataType() {
          return this.user_template_info.data_type;
        },
        TemplateSupportsAdditionalFields() {
          // Types whose records cannot store template-defined extra fields.
          // Add a data_type here to hide Additional Fields and custom-field actions.
          const unsupported = ['resource'];
          return unsupported.indexOf(this.TemplateDataType) === -1;
        },
        applicableEditorProjectModules: function() {
          return this.editor_project_modules || [];
        },
        UserTemplateClone(){
          return JSON.parse(JSON.stringify(this.UserTemplate));
        },
        UserTreeUsedKeys() {
          return this.$store.getters.getUserTreeKeys;
        },
        CoreTemplate() {
          return this.$store.state.core_template;
        },
        UserTemplate() {
          return this.$store.state.user_template;
        },
        CoreTreeItems() {
          return this.$store.state.core_tree_items;
        },
        UserTreeItems() {
          return this.$store.state.user_tree_items;
        },
        UserTreeItemsWithRoot() {
          // Create a virtual root node with data_type as the key/title
          const dataType = this.TemplateDataType || 'template';
          const dataTypeTitle = dataType.charAt(0).toUpperCase() + dataType.slice(1).replace(/-/g, ' ');
          
          // Create description node (virtual, first child)
          const descriptionNode = {
            key: 'template_description',
            title: this.$t('description') || 'Description',
            type: 'template_description',
            isVirtual: true,
            items: []
          };
          
          // Create root node with description as first child, then rest of items
          const rootNode = {
            key: 'template_root',
            title: dataTypeTitle,
            type: 'template_root',
            isVirtual: true,
            items: [descriptionNode, ...this.UserTreeItems]
          };
          
          return [rootNode];
        },
        filteredUserTreeItems() {
          const itemsToFilter = this.UserTreeItemsWithRoot;
          
          if (!this.treeSearchQuery) {
            return itemsToFilter;
          }
          
          // Filter the tree, but preserve root and description nodes
          const filtered = this.filterTreeItems(itemsToFilter, this.treeSearchQuery.toLowerCase());
          
          // Always include root and description if they exist
          if (itemsToFilter && itemsToFilter.length > 0 && itemsToFilter[0].key === 'template_root') {
            const root = itemsToFilter[0];
            // If root was filtered out, add it back with description
            if (!filtered.find(item => item.key === 'template_root')) {
              return [{
                ...root,
                items: [
                  root.items[0], // description node
                  ...this.filterTreeItems(this.UserTreeItems, this.treeSearchQuery.toLowerCase())
                ]
              }];
            }
          }
          
          return filtered;
        },
        coreTreeKeys() {
          return this.$store.state.core_tree_keys;
        },
        userTreeKeys() {
          return this.$store.state.user_tree_keys;
        },
        coreTemplateParts() {
          return this.$store.state.core_template_parts;
        },
        ActiveNode: {
          get: function() {
            return this.$store.state.active_node;
          },
          set: function(newValue) {
            this.$store.state.active_node = newValue;
          }
        },
        ActiveNodekey() {
          if (!this.ActiveNode) return null;
          const nodeKey = this.ActiveNode.key || this.ActiveNode.prop_key;
          return nodeKey ? JSON.parse(JSON.stringify(nodeKey)) : null;
        },
        ActiveNodeContainerKey(){
          if (!this.ActiveNode) return null;
          const nodeKey = this.ActiveNode.key || this.ActiveNode.prop_key;
          if (!nodeKey) return null;
          return this.getNodeContainerKey(this.UserTreeItems, nodeKey);
        },
        ActiveNodeEnum: {
          get: function() {
            if (!this.ActiveNode) return [];
            if (this.ActiveNode.enum && this.ActiveNode.enum.length > 0 && typeof(this.ActiveNode.enum[0]) == 'string') {
              let enum_list = [];
              this.ActiveNode.enum.forEach(function(item) {
                enum_list.push({
                  'code': item,
                  'label': item
                });
              });
              Vue.set(this.ActiveNode, "enum", enum_list);
              return enum_list;
            }
            return this.ActiveNode.enum || [];
          },
          set: function(newValue) {
            if (!this.ActiveNode) return;
            Vue.set(this.ActiveNode, "enum", newValue);
          }
        },
        ActiveNodeEnumStoreColumn:{
          get: function(){
            if (!this.ActiveNode) return 'both';
            if (this.ActiveNode.enum_store_column){
              return this.ActiveNode.enum_store_column;
            }
            return 'both';
          },
          set: function(newValue){
            if (!this.ActiveNode) return;
            Vue.set(this.ActiveNode, "enum_store_column", newValue);
        }
          
        },
        ActiveNodeEnumCount() {
          if (!this.ActiveNode || !this.ActiveNode.enum) {
            return 0;
          }
          return this.ActiveNode.enum.length;
        },
        ActiveNodeVocabConfigured() {
          if (!this.ActiveNode) {
            return false;
          }
          if (String(this.ActiveNode.vocabulary_source || '').toLowerCase() === 'global') {
            var gid = parseInt(this.ActiveNode.global_codelist_id, 10);
            return !isNaN(gid) && gid > 0;
          }
          return this.ActiveNodeEnumCount > 0;
        },
        ActiveNodeSchemaField() {
          if (!this.ActiveNode || this.TemplateIsCustom) {
            return null;
          }
          const schemaKeys = this.$store.state.schema_field_keys || [];
          const aliases = this.$store.state.schema_key_aliases || {};
          let path = typeof resolveTemplatePropSchemaPath === 'function'
            ? resolveTemplatePropSchemaPath(
                this.ActiveNode,
                this.$store.state.user_tree_items || [],
                schemaKeys,
                aliases
              )
            : (this.ActiveNode.prop_key || this.ActiveNode.key);
          if (!path) {
            return null;
          }
          return this.$store.getters.getSchemaFieldByDottedKey(path);
        },
        ActiveNodeHasAdditionalPrefix(){
            if (!this.ActiveNode) return false;
            const nodeKey = this.ActiveNode.key || this.ActiveNode.prop_key;
            if (!nodeKey) {
              return false;
            }
            // For custom type, don't require additional. prefix
            if (this.TemplateIsCustom) {
              return false;
            }
            return nodeKey.indexOf('additional.')==0;
        },
        ActiveCoreNode() {
          return this.$store.state.active_core_node;
        },
        ActiveNodeIsField() {
          if (!this.ActiveNode) return false;
          // Virtual nodes (root and description) are not fields
          if (this.ActiveNode.type === 'template_root' || this.ActiveNode.type === 'template_description') {
            return false;
          }
          // If it's a prop (has prop_key), it's a field
          if (this.ActiveNode.prop_key) {
            return true;
          }
          // Regular fields
          if (!this.ActiveNode.type || this.ActiveNode.type == 'section' || this.ActiveNode.type == 'section_container') {
            return false;
          }
          return true;
        },
        ActiveNodeIsRoot() {
          return this.ActiveNode && this.ActiveNode.type === 'template_root';
        },
        ActiveNodeIsDescription() {
          return this.ActiveNode && this.ActiveNode.type === 'template_description';
        },
        ActiveNodeControlledVocabColumns() {
          if (!this.ActiveNode || !this.ActiveNode.props) {
            return false;
          }
          return this.ActiveNode.props;
        },
        ActiveNodeSimpleControlledVocabColumns() {
          return [{
              'type': 'text',
              'key': 'code',
              'title': 'Code'
            },
            {
              'type': 'text',
              'key': 'label',
              'title': 'Label'
            }
          ]

        },
        ActiveArrayNodeIsNested() {
          if (!this.ActiveNode || !this.ActiveNode.type) return false;
          if (this.ActiveNode.type == 'array' || this.ActiveNode.type == 'nested_array') {
            let isNested = false;

            //check if array has props
            if (!this.ActiveNode.props) {
              return false;
            }

            this.ActiveNode.props.forEach((prop, index) => {
              if (prop && prop.props) {
                isNested = true;
              }
            });

            return isNested;
          }
          return false;
        },
        ActiveNodeIsInsideNestedArray() {
          // Check if the ActiveNode (section) is inside a nested_array
          // Sections should never show tabs, so this is mainly for clarity
          if (!this.ActiveNode || !this.ActiveNode.type) {
            return false;
          }
          
          // If it's a section, check if it's inside a nested_array
          if (this.ActiveNode.type === 'section') {
            const nodeKey = this.ActiveNode.key || this.ActiveNode.prop_key;
            if (!nodeKey) return false;
            
            // Find the parent of this section by searching the tree
            const findParent = (items, targetKey) => {
              if (!items || !Array.isArray(items)) return null;
              
              for (let item of items) {
                // Check if this item's items array contains the target section
                if (item.items && Array.isArray(item.items)) {
                  const found = item.items.find(child => {
                    const childKey = child.key || child.prop_key;
                    return childKey === targetKey;
                  });
                  
                  if (found) {
                    // Found it - return the parent
                    return item;
                  }
                  
                  // Recursively check nested items
                  const nestedResult = findParent(item.items, targetKey);
                  if (nestedResult) {
                    return nestedResult;
                  }
                }
              }
              
              return null;
            };
            
            const parent = findParent(this.UserTreeItems, nodeKey);
            // Return true if parent is a nested_array
            return parent && parent.type === 'nested_array';
          }
          
          return false;
        },
        ActiveNodeIsProp() {
          // Check if ActiveNode is actually a prop (inside an array's props array)
          if (!this.ActiveNode || !this.ActiveNode.prop_key) return false;
          // If it has prop_key, check if it's actually in an array's props
          const parent = this.findPropParentNode(this.ActiveNode.prop_key);
          return parent !== null && parent !== undefined;
        },
        propParentNode() {
          // Get the parent node for a prop
          if (!this.ActiveNode || !this.ActiveNode.prop_key) return null;
          return this.findPropParentNode(this.ActiveNode.prop_key);
        },
        MissingSectionContainers() {
          // Get all section_containers from core template
          if (!this.CoreTemplate || !this.CoreTemplate.items) {
            return [];
          }
          
          const coreContainers = this.CoreTemplate.items.filter(item => 
            item && item.type === 'section_container'
          );
          
          // Get keys of existing section_containers in user template
          if (!this.UserTemplate || !this.UserTemplate.items) {
            return coreContainers;
          }
          
          const userContainerKeys = this.UserTemplate.items
            .filter(item => item && item.type === 'section_container')
            .map(item => item.key);
          
          // Return missing ones (not in user template)
          return coreContainers.filter(container => 
            container.key && !userContainerKeys.includes(container.key)
          );
        },
        FieldsDirectlyUnderSectionContainer() {
          const issues = [];
          const items = this.UserTreeItems || (this.UserTemplate && this.UserTemplate.items) || [];
          this.collectDirectFieldsUnderSectionContainer(items, issues);
          return issues;
        },
        InvalidTemplateKeys() {
          const issues = [];
          const seenKeys = {};
          const items = this.UserTreeItems || (this.UserTemplate && this.UserTemplate.items) || [];
          this.collectInvalidTemplateKeys(items, issues, seenKeys);

          const vm = this;
          findTemplateKeyPathConflicts(items).forEach(function(entry) {
            const c = entry.conflict;
            const message = c.relation === 'parent'
              ? vm.$t('key_path_conflict_parent', { key: c.key, type: c.type })
              : vm.$t('key_path_conflict_child', { key: c.key });
            issues.push({
              key: entry.field.key,
              select_key: entry.field.key,
              title: entry.field.title || entry.field.key,
              message: message,
              prop_key: null,
              issue_type: 'invalid_key'
            });
          });

          return issues;
        },
        TemplateValidationIssues() {
          const merged = [];
          const seen = {};

          (this.InvalidTemplateKeys || []).forEach(function(issue) {
            const id = issue.issue_type + ':' + issue.key + ':' + (issue.message || '');
            if (!seen[id]) {
              seen[id] = true;
              merged.push(issue);
            }
          });

          (this.schemaAlignmentIssues || []).forEach(function(issue) {
            const id = 'enum:' + issue.key + ':' + (issue.code || '') + ':' + (issue.message || '');
            if (seen[id]) {
              return;
            }
            seen[id] = true;
            merged.push({
              key: issue.key,
              select_key: issue.select_key || issue.prop_key || issue.key,
              title: issue.title || issue.key,
              message: issue.message,
              prop_key: issue.prop_key || issue.key,
              issue_type: 'enum_mismatch',
              code: issue.code,
              allowed: issue.allowed
            });
          });

          return merged;
        },
      }
    });
  </script>


</body>

</html>