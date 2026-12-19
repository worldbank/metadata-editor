/**
 * In-app confirm dialog for the project editor, mounted once in layout.php.
 *
 *   PageConfirm.ask({ title, message, confirmLabel, cancelLabel, danger }).then(function (ok) { ... });
 *   PageConfirm.askWithOption({ ..., optionLabel }).then(function (r) { r.confirmed, r.checked });
 *   PageConfirm.leaveUnsaved(vm, message) asks before leaving a page with unsaved changes.
 *
 * Styles: "confirm dialog" in vue-app/assets/styles.css (shared with the Files page).
 */
var PageConfirm = Vue.observable({
    show: false,
    title: '',
    message: '',
    confirmLabel: '',
    cancelLabel: '',
    danger: false,
    optionLabel: '',
    checked: false,
    resolve: null
});

PageConfirm.ask = function (opts) {
    if (PageConfirm.resolve) {
        PageConfirm.resolve(false);
    }
    return new Promise(function (resolve) {
        Object.assign(PageConfirm, {
            title: '',
            message: '',
            confirmLabel: '',
            cancelLabel: '',
            danger: false,
            optionLabel: '',
            checked: false
        }, opts, { show: true, resolve: resolve });
    });
};

// same as ask, with a checkbox under the message (optionLabel); resolves { confirmed, checked }
PageConfirm.askWithOption = function (opts) {
    return PageConfirm.ask(opts).then(function (confirmed) {
        return { confirmed: confirmed, checked: confirmed && PageConfirm.checked };
    });
};

PageConfirm.close = function (result) {
    const resolve = PageConfirm.resolve;
    PageConfirm.show = false;
    PageConfirm.resolve = null;
    if (resolve) {
        resolve(result);
    }
};

PageConfirm.leaveUnsaved = function (vm, message) {
    return PageConfirm.ask({
        title: vm.$t('unsaved_changes'),
        message: message || vm.$t('confirm_unsaved_changes'),
        confirmLabel: vm.$t('leave_page'),
        cancelLabel: vm.$t('stay_on_page'),
        danger: true
    });
};

Vue.component('page-confirm-dialog', {
    data: function () {
        return { state: PageConfirm };
    },
    template: `
        <v-dialog :value="state.show" max-width="440" content-class="fm-confirm" @input="v => { if (!v) state.close(false) }">
            <v-card class="page-card">
                <div class="fm-confirm-body">
                    <div class="fm-confirm-title">
                        <v-icon v-if="state.danger" class="fm-confirm-icon">mdi-alert-circle-outline</v-icon>
                        {{ state.title }}
                    </div>
                    <p class="fm-confirm-message">{{ state.message }}</p>
                    <v-checkbox
                        v-if="state.optionLabel"
                        v-model="state.checked"
                        :label="state.optionLabel"
                        class="fm-confirm-option"
                        dense
                        hide-details
                    ></v-checkbox>
                </div>
                <div class="fm-confirm-actions">
                    <v-btn class="page-btn" outlined small @click="state.close(false)">{{ state.cancelLabel || $t('cancel') }}</v-btn>
                    <v-btn
                        class="page-btn"
                        :class="state.danger ? 'fm-btn-danger' : 'page-btn-primary'"
                        :color="state.danger ? 'error' : 'primary'"
                        depressed
                        small
                        @click="state.close(true)"
                    >{{ state.confirmLabel || $t('confirm') }}</v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
