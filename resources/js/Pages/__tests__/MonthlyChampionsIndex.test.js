import { describe, it, expect, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import Index from '../MonthlyChampions/Index.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div><slot/></div>' },
    Link: { props: ['href'], template: '<a :href="href"><slot/></a>' },
    useForm: (data) => ({ ...data, post: vi.fn(), processing: false, errors: {}, reset: vi.fn() }),
    usePage: vi.fn(() => ({ props: { auth: { user: null } } })),
}));

const champion = (id, month_name, champion_nickname, extra = {}) => ({
    id, month: `${month_name} 2026`, month_name, champion_nickname, title: null, player_id: null, avatar_url: null, deck: null, message: null, ...extra,
});
const combo = (blade, ratchet = '9-60', bit = 'Free Ball') => ({ line: 'ux', parts: { blade, ratchet, bit } });
const haydee = { champion_nickname: 'Haydee', player_id: 42, avatar_url: '/storage/avatars/haydee.jpg' };

// El mes de diciembre real: dos títulos de Haydee, cada uno con su deck, y el mensaje de fin de año.
const december = [
    champion(11, 'Noviembre', 'Ricardo, ItsMrPanda y SteveFury', { deck: { name: 'Viejo', tournament_name: 'Viejo', combos: [combo('Dran Sword')] } }),
    champion(12, 'Diciembre', 'Haydee', {
        ...haydee,
        title: 'Torneo de campeones',
        message: 'Felicitamos a la campeona.\nFelices fiestas a todos.',
        deck: { name: 'A', tournament_name: 'Campeon de campeones v2', combos: [combo('Golem Rock', '6-60', 'Wedge'), combo('Shark Scale', '1-70', 'Low Rush')] },
    }),
    champion(13, 'Diciembre', 'Haydee', {
        ...haydee,
        title: 'Torneo mensual',
        deck: { name: 'B', tournament_name: 'domingo 13/12/2026', combos: [combo('Silver Wolf'), combo('Shark Scale', '1-70', 'Low Rush')] },
    }),
];

describe('MonthlyChampions/Index', () => {
    it('shows the empty state when there are no champions yet', () => {
        const wrapper = mount(Index, { props: { groups: [] } });
        expect(wrapper.text()).toContain('Todavía no hay campeones mensuales publicados');
    });

    it('shows every month of the year as a tile, in calendar order, without the year in each one', () => {
        const wrapper = mount(Index, {
            props: { groups: [{ year: 2026, champions: [champion(2, 'Enero', 'Gustavo Santi'), champion(10, 'Octubre', 'ItsMrPanda')] }] },
        });

        const tiles = wrapper.findAll('[data-test="month"]').map((tile) => tile.text());
        expect(tiles).toHaveLength(2);
        expect(tiles[0]).toContain('Enero');
        expect(tiles[0]).toContain('Gustavo Santi');
        expect(tiles[1]).toContain('Octubre');
        expect(wrapper.text()).not.toContain('Enero 2026');
    });

    it('features the latest month with its champion, photo and every title won', () => {
        const wrapper = mount(Index, { props: { groups: [{ year: 2026, champions: december }] } });

        const featured = wrapper.find('[data-test="featured"]');
        expect(featured.text()).toContain('Diciembre');
        expect(featured.text().split('Haydee').length - 1).toBe(1);
        expect(featured.text()).toContain('Torneo de campeones');
        expect(featured.text()).toContain('Campeon de campeones v2');
        expect(featured.text()).toContain('Torneo mensual');
        expect(featured.find('img[src="/storage/avatars/haydee.jpg"]').exists()).toBe(true);
        expect(wrapper.findAll('canvas').length).toBe(1);

        // En la cuadrícula diciembre es una sola tarjeta que cuenta sus dos títulos.
        const tiles = wrapper.findAll('[data-test="month"]');
        expect(tiles).toHaveLength(2);
        expect(tiles[1].text()).toContain('2 títulos');
        expect(tiles[1].text().split('Haydee').length - 1).toBe(1);
    });

    it('shows the message of the month, keeping its line breaks', () => {
        const wrapper = mount(Index, { props: { groups: [{ year: 2026, champions: december }] } });

        const message = wrapper.find('[data-test="message"]');
        expect(message.text()).toContain('Felicitamos a la campeona.');
        expect(message.text()).toContain('Felices fiestas a todos.');
        expect(message.classes()).toContain('whitespace-pre-line');
    });

    it('lays the winning decks side by side and marks the combos played in both', () => {
        const wrapper = mount(Index, { props: { groups: [{ year: 2026, champions: december }] } });

        const decks = wrapper.findAll('[data-test="winning-deck"]');
        expect(decks).toHaveLength(2);
        expect(decks[0].text()).toContain('Torneo de campeones');
        expect(decks[0].text()).toContain('Golem Rock');
        expect(decks[0].text()).toContain('6-60');
        expect(decks[1].text()).toContain('Silver Wolf');

        const rows = decks[0].findAll('[data-test="combo"]');
        expect(rows[0].text()).not.toContain('En los 2 torneos');
        expect(rows[1].text()).toContain('Shark Scale');
        expect(rows[1].text()).toContain('En los 2 torneos');
        // Solo los del mes destacado.
        expect(wrapper.text()).not.toContain('Dran Sword');
    });

    it('renders a separate section per year, most recent year first', () => {
        const wrapper = mount(Index, {
            props: {
                groups: [
                    { year: 2027, champions: [champion(21, 'Enero', 'Nuevo')] },
                    { year: 2026, champions: [champion(2, 'Enero', 'Gustavo Santi')] },
                ],
            },
        });

        const text = wrapper.text();
        expect(text.indexOf('2027')).toBeLessThan(text.indexOf('2026'));
        expect(wrapper.findAll('[data-test="featured"]')).toHaveLength(1);
        expect(wrapper.findAll('[data-test="month"]')).toHaveLength(2);
    });

    it('never shows the add-champion option', () => {
        const wrapper = mount(Index, { props: { groups: [{ year: 2026, champions: december }] } });
        expect(wrapper.text()).not.toContain('Agregar campeón del mes');
        expect(wrapper.find('form').exists()).toBe(false);
    });
});
