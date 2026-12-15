import {applyAutoConfiguration} from './util/auto-config.util';
import {buildImportExportProfile} from './util/import-export-profile.util';
import MappingHelper from "./mapping.helper";

const {merge, cloneDeep} = Shopware.Utils.object;

import {mapping, order, autoConfiguration, componentConfiguration} from '../config/form-builder.config';

export default class FormBuilderHelper {
    constructor({
                    entity,
                    item,
                    componentName,
                    translationHelper,
                    useTabs = undefined,
                    customTabs = [],
                    masterMapping = undefined,
                    path = undefined,
                    parentColumn = {}
    }) {
        this.entity = entity ?? componentName;
        this.item = item;
        this.componentName = componentName;
        this.path = path;
        this.useTabs = useTabs;
        this.customTabs = customTabs;
        this.parentColumn = parentColumn;
        this.translationHelper = translationHelper;
        this.order = order;
        this.pageStruct = {tabs: []};
        this.columns = [];
        this.masterMapping = masterMapping;
        this.currency = null;
        this.tax = null;
        this.customFieldSets = [];
        this.initialized = false;
    }

    buildFormStruct() {
        if (this.pageStruct.tabs.length > 0) {
            console.warn(`[FormBuilderHelper] Form "${this.entity}" already built`);
            return this.pageStruct;
        }

        const fields = this.masterMapping ?? Shopware.EntityDefinition.get(this.entity).properties;

        this._build(fields);

        if (this.useTabs === undefined) {
            this.useTabs = this.columns.length >= 10 || this.customTabs.length > 0;
        }

        for (const column of this.columns) {
            this._addColumnToStruct(column, column.property);
        }

        this._sortStruct();
        this._addCustomTabs();

        return this.pageStruct;
    }

    _addCustomTabs() {
        const tabs = this.pageStruct.tabs;
        const position = tab => tab.position ?? Number.MAX_SAFE_INTEGER;
        const customTabs = [...this.customTabs].sort((a, b) => position(a) - position(b));
        let nextIndex = 0;

        for (const tab of customTabs) {
            if (!tab.name || !tab.componentName || tabs.some(existing => existing.id === tab.name)) {
                continue;
            }

            const index = Math.min(tabs.length, Math.max(nextIndex, position(tab)));
            tabs.splice(index, 0, {
                id: tab.name,
                label: this.translationHelper.getLabel('tab', tab.name),
                componentName: tab.componentName,
                attributes: tab.attributes,
                allowCreate: tab.allowCreate,
                cards: []
            });
            nextIndex = index + 1;
        }
    }

    _build(fields) {
        this._init();

        if (!this.masterMapping) {
            buildImportExportProfile(this.entity);
        }

        MappingHelper.enrichMapping(fields);

        const pluginConfig = MoorlFoundation.ModuleHelper.getByEntity(this.entity);
        const allowEdit = pluginConfig?.componentConfig?.detail?.allowEdit ?? true;

        for (const [property, field] of Object.entries(fields)) {
            if (
                field.type === 'uuid' ||
                ['createdAt', 'updatedAt', 'translations'].includes(property) ||
                field.flags?.computed
            ) continue;

            const column = this._buildColumn(field, property, fields);
            if (!column) continue;

            if (!allowEdit) {
                column.attributes.disabled = column.attributes.disabled ?? true;
            }

            this.columns.push(column);
        }

        return this.columns;
    }

    _init() {
        if (this.initialized) {
            return;
        }

        if (this.masterMapping) {
            // Mapping is set via component attribute
            this.mapping = {};

            // Loop master mapping to keep the order
            for (const [key, config] of Object.entries(this.masterMapping)) {
                if (mapping[key] !== undefined) {
                    // Add missing properties from global mapping by key
                    this.mapping[key] = merge({}, mapping[key], config);
                } else {
                    // Clone the proxy object
                    this.mapping[key] = cloneDeep(config);
                }
            }
        } else {
            // Default global mapping
            this.mapping = cloneDeep(mapping);
        }

        // Add order value to mapping entries
        let currentOrder = 0;
        for (const [key, config] of Object.entries(this.mapping)) {
            config.order = currentOrder;
            currentOrder += 10;
        }

        if (!this.entity) {
            return;
        }

        // Add mapping from entity
        const customMapping = MoorlFoundation.ModuleHelper.getEntityMapping(this.entity) ?? {};

        for (const [key, config] of Object.entries(customMapping)) {
            if (typeof config.order === 'string') {
                const orderStr = config.order;

                if (orderStr === 'first') {
                    config.order = 0;
                } else if (orderStr === 'last') {
                    config.order = 9999;
                } else {
                    const match = orderStr.match(/^(before|after):?(.*)$/);
                    if (match) {
                        const [, position, targetKey] = match;
                        const target = this.mapping[targetKey];

                        const baseOrder = target?.order ?? 9999;
                        config.order = position === 'before' ? baseOrder - 1 : baseOrder + 1;

                        if (target) {
                            config.tab ??= target.tab;
                            config.card ??= target.card;
                        }
                    } else {
                        console.error(`[FormBuilderHelper] Invalid string in order:"${orderStr}". Use "first", "last", "before:targetKey" or "after:targetKey"`);
                    }
                }
            }
        }

        merge(this.mapping, customMapping);

        this.initialized = true;
    }

    _buildColumn(field, property, fields) {
        const path = this.path ? `${this.path}.${property}` : property;

        // Init column
        const column = Object.assign({
            path,
            property,
            tab: undefined,
            card: undefined,
            cols: undefined,
            name: property, // Overridden if association field in autoConfiguration
            model: 'value', // Meteor components have no model, it will be removed in componentConfiguration
            order: this.mapping[property]?.order ?? 9999
        }, this.parentColumn);

        const attributes = {};

        // Assign from custom mapping
        if (this.mapping[property]) {
            Object.assign(column, this.mapping[property]);
            if (this.mapping[property].attributes) {
                Object.assign(attributes, this.mapping[property].attributes);
            }
        }

        // The column is a json_object and has a mapping attribute, then add a fieldset.
        if (field.type === 'json_object' && column.mapping) {
            const formBuilderHelper = new FormBuilderHelper({
                parentColumn: {tab: column.tab, card: column.card}, // just inherit position
                item: this.item[property] ?? {},
                masterMapping: column.mapping,
                translationHelper: this.translationHelper,
                path
            });

            const columns = formBuilderHelper._build(column.mapping);
            this.columns.push(...columns);

            return null;
        } else if (field.type === 'json_list' && column.mapping) {

        }

        // Early return if column should not be displayed
        if (column.hidden) return null;

        if (field.value !== undefined && this.item[property] === undefined) {
            this.item[property] = field.value;
        }

        // Run auto configuration
        const context = {
            column,
            attributes,
            field,
            property,
            fields,
            ...this.getInstanceParameters()
        };

        applyAutoConfiguration({configList: autoConfiguration, context});

        // Some properties are not available if the item is on creation
        if (column.hidden) return null;

        if (column.componentName === undefined) {
            console.warn(`[FormBuilderHelper] No component found for "${property}"...`);
            return null;
        }

        // Inherit properties from CMS element configuration
        for (const key of ['tab', 'card']) {
            if (field[key] !== undefined) {
                column[key] = field[key];
            }
        }

        // Initial label
        column.label ??= this.translationHelper.getLabel('field', property);

        // Resolve function-attributes
        for (const [key, value] of Object.entries(attributes)) {
            if (typeof value === 'function') {
                attributes[key] = value(context);
            }
        }

        // Final adjustments
        applyAutoConfiguration({configList: componentConfiguration, context});

        this._finalizeAttributes(column, attributes, field, property);

        return column;
    }

    _finalizeAttributes(column, attributes, field, property) {
        attributes.label = column.label;
        attributes.helpText = this.translationHelper.getLabel('helpText', property, false);

        if (this.item.translated?.[property] !== undefined) {
            attributes.placeholder = this.item.translated[property];
        }

        column.attributes = attributes;
    }

    getInstanceParameters() {
        return {
            entity: this.entity,
            componentName: this.componentName,
            item: this.item,
            path: this.path,
            currency: this.currency,
            tax: this.tax,
            customFieldSets: this.customFieldSets,
        }
    }

    _addColumnToStruct(column, property) {
        let tabId = this.useTabs ? column.tab : 'undefined';
        if (this.customTabs.length && tabId === 'undefined') {
            tabId = 'general';
        }

        let tab = this.pageStruct.tabs.find(t => t.id === tabId);
        if (!tab) {
            tab = {
                id: tabId,
                label: this.translationHelper.getLabel('tab', tabId),
                cards: []
            };
            this.pageStruct.tabs.push(tab);
        }

        const cardStandalone = !column.card;
        const cardId = cardStandalone ? property : column.card;
        const cardOrder = cardStandalone ? column.order : undefined;
        const cardLabel = cardStandalone ? undefined : this.translationHelper.getLabel('card', cardId);

        let card = tab.cards.find(c => c.id === cardId);
        if (!card) {
            card = {
                id: cardId,
                label: cardLabel,
                order: cardOrder,
                standalone: cardStandalone,
                fields: [],
            };
            tab.cards.push(card);
        }

        card.fields.push(column);
    }

    _sortStruct() {
        const getOrderIndex = (id) => {
            const index = this.order.indexOf(id);
            return index === -1 ? 9999 : index;
        };

        this.pageStruct.tabs.sort((a, b) => getOrderIndex(a.id) - getOrderIndex(b.id));

        this.pageStruct.tabs.forEach(tab => {
            tab.cards.sort((a, b) => {
                const aOrder = a.order ?? getOrderIndex(a.id);
                const bOrder = b.order ?? getOrderIndex(b.id);

                if (aOrder !== bOrder) return aOrder - bOrder;
                return a.id.localeCompare(b.id);
            });

            tab.cards.forEach(card => {
                card.fields.sort((a, b) => {
                    const aOrder = a.order ?? 9999;
                    const bOrder = b.order ?? 9999;

                    if (aOrder !== bOrder) return aOrder - bOrder;
                    return a.name.localeCompare(b.name);
                });
            });
        });
    }
}
