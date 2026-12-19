<template v-if="changeCaseDialog">
  <v-dialog
    v-model="changeCaseDialog"
    max-width="400"
    persistent
    content-class="page-dialog change-case-dialog"
  >
    <v-card class="page-card">
      <div class="page-dialog-head">
        <div class="page-dialog-title">{{ $t('change_case') }}</div>
        <v-btn icon small @click="changeCaseDialog = false" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
      </div>
      <div class="page-dialog-body">
        <p class="page-dialog-help">{{ $t('change_case_description') }}</p>

        <div class="page-dialog-section">
          <label class="page-dialog-label">{{ $t('type') }}</label>
          <v-select
            v-model="changeCaseType"
            label=""
            :items="[
              { text: $t('title_case'), value: 'title' },
              { text: $t('uppercase'), value: 'upper' },
              { text: $t('lowercase'), value: 'lower' }
            ]"
            item-text="text"
            item-value="value"
            outlined
            dense
            hide-details
          ></v-select>
        </div>

        <div class="page-dialog-section page-dialog-checks">
          <v-checkbox v-model="changeCaseFields" value="name" :label="$t('name')" hide-details dense></v-checkbox>
          <v-checkbox v-model="changeCaseFields" value="labl" :label="$t('label')" hide-details dense></v-checkbox>
        </div>

        <div v-if="changeCaseUpdateStatus" class="page-dialog-note is-info">{{ changeCaseUpdateStatus }}</div>
      </div>
      <div class="page-dialog-actions">
        <v-btn class="page-btn" outlined small @click="changeCaseDialog = false">{{ $t('cancel') }}</v-btn>
        <v-btn
          class="page-btn page-btn-primary"
          color="primary"
          depressed
          small
          :disabled="changeCaseFields.length === 0"
          :loading="!!changeCaseUpdateStatus"
          @click="changeCase"
        >{{ $t('apply') }}</v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>
