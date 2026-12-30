<script setup lang="ts">
import { computed, ref, watch } from 'vue';

type Item = { id: number; name: string };
const props = defineProps<{ modelValue: string; items: Item[] }>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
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
const matches = computed(() => {
    const term = query.value.trim().toLocaleLowerCase();
    return props.items.filter((item) =>
        item.name.toLocaleLowerCase().includes(term),
    );
});
function onFocus(event: FocusEvent) {
    query.value = selected.value ? '' : search.value;
    active.value = -1;
    open.value = true;
    if (selected.value) (event.target as HTMLInputElement).select();
}
function choose(item: Item) {
    emit('update:modelValue', String(item.id));
    search.value = item.name;
    query.value = '';
    open.value = false;
    active.value = -1;
}
function onInput(event: Event) {
    search.value = (event.target as HTMLInputElement).value;
    query.value = search.value;
    emit('update:modelValue', '');
    open.value = true;
    active.value = -1;
}
function onKeydown(event: KeyboardEvent) {
    if (event.key === 'ArrowDown' && matches.value.length) {
        event.preventDefault();
        open.value = true;
        active.value = Math.min(active.value + 1, matches.value.length - 1);
    } else if (event.key === 'ArrowUp' && matches.value.length) {
        event.preventDefault();
        open.value = true;
        active.value = Math.max(active.value - 1, 0);
    } else if (event.key === 'Enter' && open.value) {
        event.preventDefault();
        const item = matches.value[active.value];
        if (item) choose(item);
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
            id="description"
            role="combobox"
            :value="search"
            :aria-expanded="open && matches.length > 0"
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
            placeholder="Search expense items"
            @focus="onFocus"
            @click="open = true"
            @blur="open = false"
            @input="onInput"
            @keydown="onKeydown"
        />
        <ul
            v-if="open && matches.length"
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
        </ul>
    </div>
</template>
