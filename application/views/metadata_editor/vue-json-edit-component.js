/// JSON Edit Component
Vue.component('json-edit', {
    props: ['value'],
    data: function () {
        return {
            errorMessage: '',
            localValue: JSON.stringify(this.value),
            activeTab:0
        }
    },
    watch: {
        value(newVal) {
          this.localValue = JSON.stringify(newVal, null, 2);
        },
      },
    computed: {
        jsonValue() {
            if (!this.value){
                return "";
            }
            return JSON.stringify(this.value, null, 2);
        }
    },
    methods: {
        validateJSON: function (value) {
            try {
                JSON.parse(value);
                this.errorMessage = '';
                return true;
            } catch (e) {
                this.errorMessage = 'Invalid JSON';
                return false;
            }
        },
        update: function () {
            let value = this.localValue;
            if (this.validateJSON(value)) {
                this.$emit('input', JSON.parse(value));
            }
        },
        resetValue: function () {
            this.localValue = JSON.stringify(this.value, null, 2);
            this.validateJSON(this.localValue);
        },
        removeEmptyValues: function (obj) {
            if (typeof obj !== "object" || obj === null) {
              return obj;
            }

            let vm=this;
          
            const newObj = Array.isArray(obj) ? [] : {};
          
            for (const key in obj) {
              if (obj.hasOwnProperty(key)) {
                const value = vm.removeEmptyValues(obj[key]);
                if (value !== null && value !== undefined && !vm.isEmptyObject(value) && value !== "") {
                  newObj[key] = value;
                }
              }
            }
          
            return newObj;
          },
          
          isEmptyObject: function(obj) {
            return typeof obj === "object" && Object.keys(obj).length === 0;
          },
    },
    template: `
        <div class="json-edit-component">
            <v-tabs v-model="activeTab" class="admin-meta-json-tabs" slider-color="primary" height="32">
                <v-tab>Preview</v-tab>
                <v-tab>Edit JSON</v-tab>
            </v-tabs>
            <v-tabs-items v-model="activeTab" class="admin-meta-json-items">
                <v-tab-item>
                    <pre class="pissues-pre admin-meta-json-pre">{{ removeEmptyValues(localValue) }}</pre>
                </v-tab-item>
                <v-tab-item>
                    <v-textarea
                        v-model="localValue"
                        outlined
                        dense
                        hide-details
                        auto-grow
                        rows="6"
                        class="page-field admin-meta-json-input"
                        @input="validateJSON(localValue)"
                    ></v-textarea>
                    <div v-if="errorMessage" class="admin-meta-json-error">{{ errorMessage }}</div>
                    <div class="d-flex align-center mt-2" style="gap: 6px;">
                        <v-btn color="primary" small depressed class="page-btn page-btn-primary" @click="update">{{$t("update")}}</v-btn>
                        <v-btn outlined small class="page-btn" @click="resetValue">Reset</v-btn>
                    </div>
                </v-tab-item>
            </v-tabs-items>
        </div>
    `
});