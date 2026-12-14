<script setup>
import { computed, ref } from 'vue';
import { beyPhoto } from '../lib/beyPhoto';
import { LINES, SLOT_LABELS, slotsFor } from '../lib/beybladeLines';
import { partPhoto } from '../lib/partPhoto';

// Un combo en una sola fila: la foto del bey, su blade en grande y el resto de piezas como fichas.
const props = defineProps({
    combo: { type: Object, required: true }, // { line, parts: { slot: nombre } }
    note: { type: String, default: '' },
});

const lineLabel = computed(() => LINES.find((line) => line.value === props.combo.line)?.label ?? props.combo.line);
const broken = ref(false);
const photo = computed(() => (broken.value ? null : beyPhoto(props.combo.parts)));

const parts = computed(() => {
    const given = props.combo.parts ?? {};
    const order = slotsFor(props.combo.line);
    return Object.keys(given)
        .filter((slot) => given[slot])
        .sort((a, b) => (order.indexOf(a) + 1 || 99) - (order.indexOf(b) + 1 || 99))
        .map((slot) => ({ slot, name: given[slot], label: SLOT_LABELS[slot] ?? slot, photo: partPhoto(slot, given[slot]) }));
});
const head = computed(() => parts.value.find((part) => part.slot === 'blade' || part.slot === 'main_blade') ?? parts.value[0]);
const rest = computed(() => parts.value.filter((part) => part !== head.value));
</script>

<template>
    <article data-test="combo" class="grid grid-cols-[5.75rem_minmax(0,1fr)] items-center gap-4 bg-bx-ink p-2.5 text-white">
        <div class="flex h-23 w-23 items-center justify-center bg-bx-raised">
            <img v-if="photo" :src="photo" :alt="head?.name ?? ''" loading="lazy" class="h-21 w-21 object-contain" @error="broken = true" />
            <svg v-else aria-hidden="true" viewBox="0 0 24 24" class="h-9 w-9 text-bx-line" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M8 3h8l5 5v8l-5 5H8l-5-5V8z" /><circle cx="12" cy="12" r="3.5" />
            </svg>
        </div>
        <div class="flex min-w-0 flex-col gap-2">
            <p class="flex flex-wrap items-baseline gap-x-2.5 gap-y-1">
                <span class="text-[13px] font-extrabold italic text-bx-sky">{{ lineLabel }}</span>
                <span class="bx-name text-xl [overflow-wrap:anywhere]">{{ head?.name }}</span>
                <span v-if="note" class="text-[13px] font-bold text-bx-orange">{{ note }}</span>
            </p>
            <ul v-if="rest.length" class="flex flex-wrap gap-2">
                <li v-for="part in rest" :key="part.slot" class="flex items-center gap-2 bg-bx-raised py-1 pl-1 pr-3 text-sm">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center bg-bx-panel">
                        <img v-if="part.photo" :src="part.photo" alt="" loading="lazy" class="h-7 w-7 object-contain" />
                    </span>
                    <span><span class="text-zinc-400">{{ part.label }}</span> <span class="font-bold">{{ part.name }}</span></span>
                </li>
            </ul>
        </div>
    </article>
</template>
