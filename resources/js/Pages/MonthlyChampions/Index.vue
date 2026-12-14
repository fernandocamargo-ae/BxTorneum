<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Avatar from '../../Components/Avatar.vue';
import BeyArena from '../../Components/BeyArena.vue';
import ComboRow from '../../Components/ComboRow.vue';

const props = defineProps({
    groups: { type: Array, default: () => [] },
});

// El último mes publicado del año más reciente va destacado; un mes puede tener varios títulos.
const latest = computed(() => props.groups[0]?.champions.at(-1) ?? null);
const latestTitles = computed(() => props.groups[0]?.champions.filter((champion) => champion.month === latest.value?.month) ?? []);
const latestNames = computed(() => [...new Set(latestTitles.value.map((champion) => champion.champion_nickname))]);
const latestChampion = computed(() => (latestNames.value.length === 1 ? latestTitles.value.find((champion) => champion.player_id) ?? null : null));
const message = computed(() => latestTitles.value.find((champion) => champion.message)?.message ?? null);
const decks = computed(() => latestTitles.value.filter((champion) => champion.deck?.combos?.length));

// Los combos que se repiten en los decks del mes se marcan: dicen mucho de cómo ganó.
const comboKey = (combo) => Object.values(combo.parts ?? {}).join('|');
function repeatNote(combo) {
    const times = decks.value.filter((champion) => champion.deck.combos.some((other) => comboKey(other) === comboKey(combo))).length;
    return times > 1 ? `En los ${times} torneos` : '';
}

// Un mosaico por mes: varios títulos del mismo mes van juntos en uno.
function monthsOf(group) {
    const months = [];
    for (const champion of group.champions) {
        let month = months.find((item) => item.month === champion.month);
        if (!month) {
            month = { month: champion.month, month_name: champion.month_name, names: [], titles: 0 };
            months.push(month);
        }
        if (!month.names.includes(champion.champion_nickname)) month.names.push(champion.champion_nickname);
        month.titles++;
    }
    return months;
}
const isLatestMonth = (group, month) => group === props.groups[0] && month.month === latest.value?.month;
</script>

<template>
    <Head title="Campeones mensuales" />

    <h1 class="bx-title mb-8">Campeones mensuales</h1>

    <div v-if="groups.length" class="space-y-14">
        <section v-for="(group, i) in groups" :key="group.year" class="space-y-10">
            <h2 class="bx-title bx-outline [--bx-stroke:var(--color-bx-rail)]">{{ group.year }}</h2>

            <template v-if="i === 0 && latest">
                <div
                    data-test="featured"
                    class="grid overflow-hidden bg-bx-cobalt [clip-path:polygon(28px_0,calc(100%-28px)_0,100%_28px,100%_calc(100%-28px),calc(100%-28px)_100%,28px_100%,0_calc(100%-28px),0_28px)] lg:grid-cols-2"
                >
                    <div class="flex flex-col justify-center gap-6 px-6 py-8 sm:px-10 sm:py-10">
                        <p class="bx-heading self-start bg-bx-ink px-4 py-1 text-lg">{{ latest.month_name }}</p>
                        <div class="flex items-center gap-5">
                            <Avatar
                                v-if="latestChampion?.avatar_url"
                                :nickname="latestNames[0]"
                                :url="latestChampion.avatar_url"
                                size="h-20 w-20 sm:h-24 sm:w-24"
                            />
                            <p class="bx-name min-w-0 text-5xl [overflow-wrap:anywhere] sm:text-7xl">{{ latestNames.join(' y ') }}</p>
                        </div>
                        <ul v-if="latestTitles.some((champion) => champion.title)" class="flex flex-col gap-2.5">
                            <li
                                v-for="champion in latestTitles.filter((item) => item.title)"
                                :key="champion.id"
                                class="flex flex-wrap items-center gap-x-3.5 gap-y-1.5 bg-bx-ink/55 px-4 py-3"
                            >
                                <span class="bx-tag">{{ champion.title }}</span>
                                <span v-if="champion.deck" class="font-bold [overflow-wrap:anywhere]">{{ champion.deck.tournament_name }}</span>
                            </li>
                        </ul>
                    </div>
                    <div class="relative min-h-[22rem] overflow-hidden bg-[#1b35c9] lg:min-h-[26rem]">
                        <svg aria-hidden="true" viewBox="0 0 500 520" preserveAspectRatio="xMidYMid slice" class="absolute inset-0 h-full w-full">
                            <g transform="rotate(-52 250 260)">
                                <rect x="-200" y="136" width="900" height="18" fill="#1b35c9" />
                                <rect x="-200" y="160" width="900" height="6" fill="#4fc3f7" />
                                <rect x="-200" y="172" width="900" height="52" fill="#2453e6" />
                                <rect x="-200" y="228" width="900" height="9" fill="#eaf3ff" />
                                <rect x="-200" y="241" width="900" height="40" fill="#3f86ff" />
                                <rect x="-200" y="285" width="900" height="18" fill="#4fc3f7" />
                                <rect x="-200" y="307" width="900" height="46" fill="#2453e6" />
                            </g>
                        </svg>
                        <BeyArena :count="3" :finishes="false" :radius="0.255" :scale="0.94" :cy="0.5" label="Batalla de tres beys que van cambiando" class="absolute inset-0 h-full w-full" />
                    </div>
                </div>

                <div v-if="message" class="bx-plate px-6 py-7 sm:px-10 sm:py-9">
                    <p data-test="message" class="max-w-[68ch] whitespace-pre-line text-lg leading-relaxed font-medium [text-wrap:pretty] sm:text-xl">{{ message }}</p>
                </div>

                <div v-if="decks.length" class="space-y-5">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-5 gap-y-1">
                        <h3 class="bx-heading text-3xl">Decks ganadores</h3>
                        <p class="text-zinc-300">Los combos con los que {{ latestNames.join(' y ') }} ganó cada torneo</p>
                    </div>
                    <div class="grid gap-5 lg:grid-cols-2">
                        <div v-for="champion in decks" :key="champion.id" data-test="winning-deck" class="bx-panel flex flex-col gap-3.5 p-5 sm:p-6">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-bx-line pb-3.5">
                                <span v-if="champion.title" class="bx-tag">{{ champion.title }}</span>
                                <span class="text-lg font-extrabold [overflow-wrap:anywhere]">{{ champion.deck.tournament_name }}</span>
                            </div>
                            <ComboRow v-for="(combo, n) in champion.deck.combos" :key="n" :combo="combo" :note="repeatNote(combo)" />
                        </div>
                    </div>
                </div>

                <h3 class="bx-heading text-3xl">Todos los campeones de {{ group.year }}</h3>
            </template>

            <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <li
                    v-for="month in monthsOf(group)"
                    :key="month.month"
                    data-test="month"
                    class="flex min-h-24 flex-col gap-1.5 px-5 py-4"
                    :class="isLatestMonth(group, month) ? 'bg-bx-cobalt text-white shadow-[inset_0_-6px_0_var(--color-bx-rail)]' : 'bg-bx-plate text-bx-ink'"
                >
                    <span class="text-sm font-bold" :class="isLatestMonth(group, month) ? 'text-[#c9d6ff]' : 'text-bx-plate-text'">
                        {{ month.month_name }}<template v-if="month.titles > 1"> · {{ month.titles }} títulos</template>
                    </span>
                    <span class="text-lg font-black leading-tight [font-stretch:94%] [overflow-wrap:anywhere]">{{ month.names.join(' y ') }}</span>
                </li>
            </ul>
        </section>
    </div>

    <div v-else class="bx-panel p-12 text-center text-zinc-300">
        Todavía no hay campeones mensuales publicados.
    </div>
</template>
