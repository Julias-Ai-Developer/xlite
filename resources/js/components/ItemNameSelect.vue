<script setup lang="ts">
import { computed, ref, watch } from 'vue';

type Item = { id: number; name: string };
const props = defineProps<{
    modelValue: string;
    newItemName: string;
    items: Item[];
    canCreate: boolean;
}>();
const emit = defineEmits<{
    'update:modelValue': [value: string];
    'update:newItemName': [value: string];
}>();
const open = ref(false);
const active = ref(-1);
const search = ref('');
const query = ref('');
const selected = computed(() =>
    props.items.find((item) => String(item.id) === props.modelValue),
);
watch(
    selected,
    (item) => {
        if (item) {
            search.value = item.name;
            query.value = '';
        }
    },
    { immediate: true },
);
watch(
    () => props.newItemName,
    (name) => {
        if (name) search.value = name;
        else if (!selected.value) search.value = '';
    },
);
watch(
    () => props.modelValue,
    (id) => {
        if (!id && !props.newItemName) {
            search.value = '';
            query.value = '';
        }
    },
);
const matches = computed(() => {
    const term = query.value.trim().toLocaleLowerCase();
    return props.items.filter((item) =>
        item.name.toLocaleLowerCase().includes(term),
    );
});
const exactMatch = computed(() => {
    const term = search.value.trim().toLocaleLowerCase();
    return props.items.find((item) => item.name.toLocaleLowerCase() === term);
});
const canOfferCreate = computed(
    () => props.canCreate && search.value.trim() !== '' && !exactMatch.value,
);
function onFocus(event: FocusEvent) {
    query.value = selected.value ? '' : search.value;
    active.value = -1;
    open.value = true;
    if (selected.value) (event.target as HTMLInputElement).select();
}
function choose(item: Item) {
    emit('update:modelValue', String(item.id));
    emit('update:newItemName', '');
    search.value = item.name;
    query.value = '';
    open.value = false;
    active.value = -1;
}
function chooseNew() {
    emit('update:modelValue', '');
    emit('update:newItemName', search.value.trim());
    query.value = '';
    open.value = false;
    active.value = -1;
}
function onInput(event: Event) {
    search.value = (event.target as HTMLInputElement).value;
    query.value = search.value;
    const exact = props.items.find(
        (item) =>
            item.name.toLocaleLowerCase() ===
            search.value.trim().toLocaleLowerCase(),
    );
    if (exact) {
        choose(exact);
        return;
    }
    emit('update:modelValue', '');
    emit('update:newItemName', search.value);
    open.value = true;
    active.value = -1;
}
function onKeydown(event: KeyboardEvent) {
    const optionCount = matches.value.length + Number(canOfferCreate.value);
    if (event.key === 'ArrowDown' && optionCount) {
        event.preventDefault();
        open.value = true;
        active.value = Math.min(active.value + 1, optionCount - 1);
    } else if (event.key === 'ArrowUp' && optionCount) {
        event.preventDefault();
        open.value = true;
        active.value = Math.max(active.value - 1, 0);
    } else if (event.key === 'Enter' && open.value) {
        event.preventDefault();
        const index = active.value < 0 ? 0 : active.value;
        const item = matches.value[index];
        if (item) choose(item);
        else if (canOfferCreate.value) chooseNew();
    } else if (event.key === 'Escape' && open.value) {
        event.preventDefault();
        event.stopPropagation();
        open.value = false;
        active.value = -1;
    }
}
</script>
<template>
    <div class="relative">
        <input
            id="expense-item-name"
            role="combobox"
            :value="search"
            :aria-expanded="open && (matches.length > 0 || canOfferCreate)"
            aria-controls="item-name-options"
            :aria-activedescendant="
                open && active >= 0 ? `item-option-${active}` : undefined
            "
            aria-autocomplete="list"
            aria-describedby="item-name-help"
            autocomplete="off"
            required
            maxlength="255"
            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
            placeholder="Type or search expense items"
            @focus="onFocus"
            @click="open = true"
            @blur="open = false"
            @input="onInput"
            @keydown="onKeydown"
        />
        <ul
            v-if="open && (matches.length || canOfferCreate)"
            id="item-name-options"
            role="listbox"
            aria-label="Expense items"
            class="absolute z-10 mt-1 max-h-48 w-full overflow-auto rounded-md border bg-popover py-1 text-popover-foreground shadow-lg"
        >
            <li
                v-for="(item, index) in matches"
                :id="`item-option-${index}`"
                :key="item.id"
                role="option"
                :aria-selected="String(item.id) === modelValue"
                :class="[
                    'cursor-pointer px-3 py-2 text-sm',
                    active === index ? 'bg-accent' : 'hover:bg-accent',
                ]"
                @mouseenter="active = index"
                @mousedown.prevent
                @click="choose(item)"
            >
                {{ item.name }}
            </li>
            <li
                v-if="canOfferCreate"
                :id="`item-option-${matches.length}`"
                role="option"
                :aria-selected="active === matches.length"
                :class="[
                    'cursor-pointer px-3 py-2 text-sm',
                    active === matches.length
                        ? 'bg-accent'
                        : 'hover:bg-accent',
                ]"
                @mouseenter="active = matches.length"
                @mousedown.prevent
                @click="chooseNew"
            >
                Create “{{ search.trim() }}” as a new item
            </li>
        </ul>
    </div>
</template>
