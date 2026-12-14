<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Avatar from '../../Components/Avatar.vue';
import BeyArena from '../../Components/BeyArena.vue';
import ComboCard from '../../Components/ComboCard.vue';

const props = defineProps({
    groups: { type: Array, default: () => [] },
});

// El último mes publicado del año más reciente va destacado; la tabla conserva todos los meses.
const latest = computed(() => props.groups[0]?.champions.at(-1) ?? null);

// Un mes puede tener varios títulos (mensual, torneo de campeones…): el destacado los junta.
const latestTitles = computed(() => props.groups[0]?.champions.filter((champion) => champion.month === latest.value?.month) ?? []);
const latestNames = computed(() => [...new Set(latestTitles.value.map((champion) => champion.champion_nickname))]);
const latestDecks = computed(() => latestTitles.value.filter((champion) => champion.deck?.combos?.length));
const latestAvatar = computed(() => (latestNames.value.length === 1 ? latestTitles.value.find((champion) => champion.avatar_url)?.avatar_url : null));

// En la tabla el mes se escribe solo en su primera fila.
const isFirstOfMonth = (champions, index) => index === 0 || champions[index - 1].month !== champions[index].month;
</script>

<template>
    <Head title="Campeones mensuales" />

    <h1 class="bx-title mb-8">Campeones mensuales</h1>

    <div v-if="groups.length" class="space-y-12">
        <section v-for="(group, i) in groups" :key="group.year">
            <h2 class="bx-title bx-outline mb-5 [--bx-stroke:var(--color-bx-rail)]">{{ group.year }}</h2>

            <div class="grid items-stretch gap-5" :class="i === 0 && latest ? 'lg:grid-cols-[minmax(0,11fr)_minmax(0,13fr)]' : ''">
                <div v-if="i === 0 && latest" data-test="featured" class="relative flex min-h-[30rem] flex-col justify-end overflow-hidden bg-bx-cobalt [clip-path:polygon(28px_0,calc(100%-28px)_0,100%_28px,100%_100%,0_100%,0_28px)]">
                    <svg aria-hidden="true" viewBox="0 0 500 520" preserveAspectRatio="xMidYMid slice" class="absolute inset-0 h-full w-full">
                        <g transform="rotate(-52 250 260)">
                            <rect x="250" y="136" width="700" height="18" fill="#1b35c9" />
                            <rect x="250" y="160" width="700" height="6" fill="#4fc3f7" />
                            <rect x="250" y="172" width="700" height="52" fill="#2453e6" />
                            <rect x="250" y="228" width="700" height="9" fill="#eaf3ff" />
                            <rect x="250" y="241" width="700" height="40" fill="#3f86ff" />
                            <rect x="250" y="285" width="700" height="18" fill="#4fc3f7" />
                            <rect x="250" y="307" width="700" height="46" fill="#2453e6" />
                            <rect x="250" y="358" width="700" height="8" fill="#eaf3ff" />
                            <rect x="250" y="372" width="700" height="16" fill="#1b35c9" />
                        </g>
                    </svg>
                    <BeyArena :count="3" :finishes="false" :radius="0.255" :scale="0.94" :cy="0.52" label="Batalla de tres beys que van cambiando" class="absolute inset-x-0 top-0 h-[calc(100%-7.5rem)] w-full" />
                    <p class="bx-heading absolute left-7 top-7 bg-bx-ink px-4 py-1 text-lg">{{ latest.month_name }}</p>
                    <div class="relative bg-bx-ink px-6 pb-7 pt-6">
                        <div class="flex items-center gap-4">
                            <Avatar v-if="latestAvatar" :nickname="latestNames[0]" :url="latestAvatar" size="h-16 w-16" />
                            <p class="bx-name min-w-0 text-4xl [overflow-wrap:anywhere] sm:text-5xl">{{ latestNames.join(' y ') }}</p>
                        </div>
                        <ul v-if="latestTitles.some((champion) => champion.title)" class="mt-4 flex flex-wrap gap-2">
                            <li v-for="champion in latestTitles.filter((item) => item.title)" :key="champion.id" class="bx-tag">{{ champion.title }}</li>
                        </ul>
                    </div>
                </div>

                <div class="bx-plate px-5 py-6 sm:px-8">
                    <div class="relative pl-9">
                        <div aria-hidden="true" class="bx-rail-y absolute bottom-6 left-0 top-9 w-[22px]"></div>
                        <table class="w-full text-left">
                            <thead class="text-bx-plate-text">
                                <tr>
                                    <th scope="col" class="pb-2 pr-3 font-bold">Mes</th>
                                    <th scope="col" class="pb-2 font-bold">Campeón</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(champion, index) in group.champions"
                                    :key="champion.id"
                                    :class="isFirstOfMonth(group.champions, index) ? 'border-t-2 border-[#b3bdd2]' : ''"
                                >
                                    <td class="whitespace-nowrap py-3 pr-4 align-top font-semibold text-bx-plate-text">
                                        <template v-if="isFirstOfMonth(group.champions, index)">{{ champion.month_name }}</template>
                                    </td>
                                    <td class="py-3">
                                        <div class="flex items-center gap-3">
                                            <Avatar v-if="champion.player_id" :nickname="champion.champion_nickname" :url="champion.avatar_url" size="h-9 w-9" :zoom="false" />
                                            <div class="min-w-0">
                                                <Link
                                                    v-if="champion.player_id"
                                                    :href="`/players/${champion.player_id}`"
                                                    class="text-lg font-extrabold leading-tight [font-stretch:94%] hover:underline"
                                                >{{ champion.champion_nickname }}</Link>
                                                <span v-else class="text-lg font-extrabold leading-tight [font-stretch:94%]">{{ champion.champion_nickname }}</span>
                                                <p v-if="champion.title" class="text-sm font-semibold text-bx-plate-text">{{ champion.title }}</p>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div v-if="i === 0 && latestDecks.length" class="bx-panel mt-5 px-5 py-6 sm:px-8">
                <h3 class="bx-heading text-2xl">Decks ganadores</h3>
                <p class="mt-1 text-zinc-300">Los combos con los que {{ latestNames.join(' y ') }} ganó en {{ latest.month_name.toLowerCase() }}.</p>
                <div v-for="champion in latestDecks" :key="champion.id" data-test="winning-deck" class="mt-6">
                    <div class="mb-4 flex flex-wrap items-center gap-x-3 gap-y-2">
                        <span v-if="champion.title" class="bx-tag">{{ champion.title }}</span>
                        <span class="font-bold text-zinc-100 [overflow-wrap:anywhere]">{{ champion.deck.tournament_name }}</span>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <ComboCard v-for="(combo, n) in champion.deck.combos" :key="n" :combo="combo" />
                    </div>
                </div>
            </div>
        </section>
    </div>

    <div v-else class="bx-panel p-12 text-center text-zinc-300">
        Todavía no hay campeones mensuales publicados.
    </div>
</template>
