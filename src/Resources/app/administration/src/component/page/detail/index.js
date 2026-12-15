import template from './index.html.twig';

Shopware.Component.register('moorl-page-detail', {
    template,

    inject: ['acl'],

    computed: {
        customTabs() {
            const tabs = MoorlFoundation.ModuleHelper.getByEntity(this.entity)?.customTabs ?? [];
            return tabs.filter(tab => !tab.privilege || this.acl.can(tab.privilege));
        }
    },

    props: {
        entity: {
            type: String,
            required: true,
        },
        componentName: {
            type: String,
            required: true
        },
        item: {
            type: Object,
            required: true,
        }
    }
});
