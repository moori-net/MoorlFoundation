import template from './index.html.twig';

Shopware.Component.register('moorl-abstract-page-list', {
    template,

    inject: ['filterFactory'],

    mixins: [
        Shopware.Mixin.getByName('listing'),
        Shopware.Mixin.getByName('moorl-listing'),
    ],

    data() {
        return {
            entity: null,
            items: null,
            showImportModal: false,
            showExportModal: false,
            isLoading: true,
            activeFilterNumber: 0,
            filterCriteria: []
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle()
        };
    },

    computed: {
        indexPage() {
            let name = this.$route.name;
            let parts = name.split(".");
            let currentPath = parts.pop();
            return currentPath === 'index';
        }
    },

    methods: {
        async getList() {
            this.isLoading = true;

            await this.initListHelper();

            // Without admin search fields, let the DAL rank the existing search term.
            const searchConfig = Shopware.Module.getModuleByEntityName(this.entity)?.manifest.defaultSearchConfiguration;
            this.searchConfigEntity = Object.keys(searchConfig ?? {}).length ? this.entity : null;
            this.storeKey = `grid.filter.${this.entity}`;

            let criteria = await Shopware.Service('filterService').mergeWithStoredFilters(this.storeKey, this.itemCriteria);

            criteria = await this.addQueryScores(this.term, criteria);

            if (!this.entitySearchable) {
                this.total = 0;
                this.isLoading = false;

                return false;
            }

            if (this.freshSearchTerm) {
                criteria.resetSorting();
            }

            await this.loadItems(criteria);
        },

        getItemRoute(target) {
            if (this.indexPage) {
                return undefined;
            }

            let name = this.$route.name;
            let parts = name.split(".");
            parts.pop();
            parts.push(target ?? 'detail');

            return parts.join(".");
        },

        onCreateItem() {
            this.$router.push({
                name: this.getItemRoute('create')
            });
        },

        async onDuplicate(reference) {
            const behavior = {
                cloneChildren: true,
                overwrites: {
                    name: `${reference.name} [${this.$t('global.default.duplicate')}]`,
                    locked: false
                }
            };

            const duplicate = await this.itemRepository.clone(reference.id, behavior, Shopware.Context.api);

            if (this.indexPage) {
                this.getList();

                return Promise.resolve();
            }

            await this.$router.push({
                name: this.getItemRoute('detail'),
                params:{id: duplicate.id}
            });

            return Promise.resolve();
        },

        updateSelection(selection) {
            this.selection = selection;
        },

        updateTotal({total}) {
            this.total = total;
        },

        onCloseModal() {
            this.showImportModal = false;
            this.showExportModal = false;
            this.showModal = false;
        },

        onRefresh() {
            this.getList();
        },

        onChangeLanguage() {
            this.getList();
        },

        onImportModal() {
            this.showImportModal = true;
        },

        onExportModal() {
            this.showExportModal = true;
        }
    }
});
