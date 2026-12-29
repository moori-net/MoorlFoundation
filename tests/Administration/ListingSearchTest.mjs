import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';

let list;
const modules = {
    plain: { manifest: {} },
    empty: { manifest: { defaultSearchConfiguration: {} } },
    configured: { manifest: { defaultSearchConfiguration: { name: { _searchable: true, _score: 500 } } } },
    disabled: { manifest: { defaultSearchConfiguration: { name: { _searchable: false } } } },
};

globalThis.Shopware = {
    Module: { getModuleByEntityName: entity => modules[entity] },
    Mixin: { getByName: () => ({}) },
    Component: { register: (_, config) => { list = config; } },
    Service: () => ({ mergeWithStoredFilters: async (_, criteria) => criteria }),
};

const source = await readFile(new URL('../../src/Resources/app/administration/src/abstract/page/list/index.js', import.meta.url), 'utf8');
await import(`data:text/javascript,${encodeURIComponent(source.replace("import template from './index.html.twig';", "const template = '';"))}`);

async function search(entity) {
    const context = {
        entity,
        term: 'example',
        itemCriteria: { term: 'example' },
        entitySearchable: true,
        async initListHelper() {},
        async addQueryScores(term, criteria) {
            this.scoringEntity = this.searchConfigEntity;
            return criteria;
        },
        async loadItems(criteria) { this.request = criteria; },
    };
    await list.methods.getList.call(context);
    return context;
}

test('lists without admin search fields pass the search term to the DAL', async () => {
    for (const entity of ['plain', 'empty', 'unregistered']) {
        const { scoringEntity, request } = await search(entity);
        assert.equal(scoringEntity, null);
        assert.equal(request.term, 'example');
    }
});

test('Shopware handles explicit search configurations even when fields are disabled', async () => {
    for (const entity of ['configured', 'disabled']) {
        assert.equal((await search(entity)).scoringEntity, entity);
    }
});
