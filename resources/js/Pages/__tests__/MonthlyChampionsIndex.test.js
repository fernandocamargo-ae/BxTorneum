import { describe, it, expect, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import Index from '../MonthlyChampions/Index.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div><slot/></div>' },
    Link: { props: ['href'], template: '<a :href="href"><slot/></a>' },
    useForm: (data) => ({ ...data, post: vi.fn(), processing: false, errors: {}, reset: vi.fn() }),
    usePage: vi.fn(() => ({ props: { auth: { user: null } } })),
}));

describe('MonthlyChampions/Index', () => {
    it('shows the empty state when there are no champions yet', () => {
        const wrapper = mount(Index, { props: { groups: [] } });
        expect(wrapper.text()).toContain('Todavía no hay campeones mensuales publicados');
    });

    it('lists months chronologically inside a year heading, as a table without images', async () => {
        const { usePage } = await import('@inertiajs/vue3');
        usePage.mockReturnValueOnce({ props: { auth: { user: null } } });

        const wrapper = mount(Index, {
            props: {
                groups: [
                    {
                        year: 2026,
                        champions: [
                            { id: 2, month: 'Enero 2026', month_name: 'Enero', champion_nickname: 'Gustavo Santi' },
                            { id: 10, month: 'Octubre 2026', month_name: 'Octubre', champion_nickname: 'ItsMrPanda' },
                        ],
                    },
                ],
            },
        });

        const text = wrapper.text();
        expect(wrapper.find('table').exists()).toBe(true);
        expect(text).toContain('2026');
        // Chronological: Enero appears before Octubre in the rendered rows.
        const rows = wrapper.find('table').text();
        expect(rows.indexOf('Enero')).toBeLessThan(rows.indexOf('Octubre'));
        expect(text).toContain('Gustavo Santi');
        expect(text).toContain('ItsMrPanda');
        // Month cells drop the redundant year; the year is the heading.
        expect(text).not.toContain('Enero 2026');
        expect(wrapper.find('img').exists()).toBe(false);
        expect(text).not.toContain('Agregar campeón del mes');
    });

    it('features the most recent month of the most recent year, once', () => {
        const champion = (id, month_name, champion_nickname) => ({ id, month: month_name, month_name, champion_nickname });
        const wrapper = mount(Index, {
            props: {
                groups: [
                    { year: 2027, champions: [champion(3, 'Enero', 'Ana'), champion(4, 'Febrero', 'Beto')] },
                    { year: 2026, champions: [champion(1, 'Diciembre', 'Caro')] },
                ],
            },
        });

        expect(wrapper.findAll('canvas').length).toBe(1);
        expect(wrapper.text().split('Beto').length - 1).toBe(2); // destacado + su fila
        expect(wrapper.text().split('Caro').length - 1).toBe(1);
    });

    it('shows every title of a month with the linked player, and features them together', () => {
        const haydee = { champion_nickname: 'Haydee', player_id: 42, avatar_url: '/storage/avatars/haydee.jpg' };
        const wrapper = mount(Index, {
            props: {
                groups: [{
                    year: 2026,
                    champions: [
                        { id: 11, month: 'Noviembre 2026', month_name: 'Noviembre', champion_nickname: 'Ricardo, ItsMrPanda y SteveFury', title: null, player_id: null, avatar_url: null },
                        { id: 12, month: 'Diciembre 2026', month_name: 'Diciembre', title: 'Torneo de campeones', ...haydee },
                        { id: 13, month: 'Diciembre 2026', month_name: 'Diciembre', title: 'Torneo mensual', ...haydee },
                    ],
                }],
            },
        });

        const table = wrapper.find('table');
        expect(table.text().split('Diciembre').length - 1).toBe(1); // el mes una sola vez
        expect(table.text()).toContain('Torneo de campeones');
        expect(table.text()).toContain('Torneo mensual');
        expect(table.findAll('a[href="/players/42"]').length).toBe(2);
        expect(table.findAll('img[src="/storage/avatars/haydee.jpg"]').length).toBe(2);
        // Noviembre sigue como texto, sin foto ni enlace.
        const november = table.findAll('tbody tr')[0];
        expect(november.find('img').exists()).toBe(false);
        expect(november.find('a').exists()).toBe(false);

        const featured = wrapper.find('[data-test="featured"]');
        expect(featured.text()).toContain('Diciembre');
        expect(featured.text().split('Haydee').length - 1).toBe(1);
        expect(featured.text()).toContain('Torneo de campeones');
        expect(featured.text()).toContain('Torneo mensual');
        expect(featured.find('img[src="/storage/avatars/haydee.jpg"]').exists()).toBe(true);
    });

    it('renders a separate section per year, most recent year first', () => {
        const wrapper = mount(Index, {
            props: {
                groups: [
                    { year: 2027, champions: [{ id: 11, month: 'Enero 2027', month_name: 'Enero', champion_nickname: 'Nuevo' }] },
                    { year: 2026, champions: [{ id: 2, month: 'Enero 2026', month_name: 'Enero', champion_nickname: 'Gustavo Santi' }] },
                ],
            },
        });

        const text = wrapper.text();
        expect(wrapper.findAll('table').length).toBe(2);
        expect(text.indexOf('2027')).toBeLessThan(text.indexOf('2026'));
    });

    it('never shows the add-champion option', () => {
        const wrapper = mount(Index, {
            props: {
                groups: [
                    { year: 2026, champions: [{ id: 2, month: 'Enero 2026', month_name: 'Enero', champion_nickname: 'Gustavo Santi' }] },
                ],
            },
        });

        expect(wrapper.text()).not.toContain('Agregar campeón del mes');
        expect(wrapper.find('form').exists()).toBe(false);
    });
});
