///Project sharing summary component - users + collections
Vue.component('vue-summary-sharing-stats', {
    props:[],
    data: function () {    
        return {
            project_users: [],
            dialog_share_project: false,            
        }
    },
    created: function(){    
        this.loadProjectUsers();
    },

    watch:{
        dialog_share_project: function(){
            if(this.dialog_share_project == false){
                this.loadProjectUsers();
            }
        }
    },
    
    computed: {
        ProjectID(){
            return this.$store.state.project_id;
        },
        canEdit(){
            return this.$store.getters.getUserHasEditAccess;
        },
        sortedUsers(){
            var rank = { admin: 0, edit: 1, view: 2 };
            return this.project_users.slice().sort(function(a, b){
                var ra = rank[a.permissions] !== undefined ? rank[a.permissions] : 3;
                var rb = rank[b.permissions] !== undefined ? rank[b.permissions] : 3;
                return ra - rb || String(a.username).localeCompare(String(b.username));
            });
        },
    },
    methods:{
        loadProjectUsers: function(){
            let vm = this;
            let url = CI.base_url + '/api/share/list/' + this.ProjectID;

            axios.get(url)
            .then(response => {
                vm.project_users = response.data.users;
            })
            .catch(function (error) {
                console.log(error);
            });            
        },
        initials: function(user){
            var name = String(user.username || user.email || '?').trim();
            return name.substring(0, 2).toUpperCase();
        },
        roleLabel: function(permission){
            var labels = { view: 'role_viewer', edit: 'role_editor', admin: 'role_admin' };
            return labels[permission] ? this.$t(labels[permission]) : permission;
        },
    },    
    template: `
    <div class="project-summary-sharing-component">
        <v-card class="page-card">
            <div class="page-card-head">
                <h6 class="page-card-title">
                    {{$t("Collaborators")}}
                    <span v-if="project_users.length" class="page-group-count">{{project_users.length}}</span>
                </h6>
                <div class="page-card-actions">
                    <v-btn v-if="canEdit" class="page-btn" outlined small @click="dialog_share_project=true">
                        <v-icon small>mdi-account-plus-outline</v-icon>{{$t("share")}}
                    </v-btn>
                </div>
            </div>
            <div class="ov-card-body">
                <div v-if="project_users.length==0" class="ov-empty">{{$t("no_collaborators")}}</div>
                <div v-else class="ov-tags">
                    <span v-for="user in sortedUsers" :key="user.user_id" class="ov-tag ov-person-tag" :title="user.email + ' · ' + roleLabel(user.permissions)">
                        <span class="ov-avatar">{{initials(user)}}</span>
                        <span class="ov-name">{{user.username}}</span>
                        <span v-if="user.permissions=='admin' || user.permissions=='edit'" class="ov-role" :class="'is-' + user.permissions">{{roleLabel(user.permissions)}}</span>
                    </span>
                </div>
            </div>
        </v-card>

        <vue-project-share v-model="dialog_share_project" :project_id="ProjectID"></vue-project-share>
    </div>
    `
});
