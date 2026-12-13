import { describe, it, expect, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import Show from '../Tournament/Show.vue';

vi.mock('@inertiajs/vue3', async () => {
    const { reactive } = await import('vue');
    return {
        Link: { props: ['href'], template: '<a :href="href"><slot/></a>' },
        Head: { template: '<div><slot/></div>' },
        router: { post: vi.fn(), patch: vi.fn(), visit: vi.fn(), delete: vi.fn() },
        useForm: vi.fn((data) => reactive({ ...data, post: vi.fn(), patch: vi.fn(), clearErrors: vi.fn(), reset: vi.fn(), processing: false, errors: {} })),
        usePage: vi.fn(() => ({ props: { auth: { user: { is_admin: false } } } })),
    };
});
// La foto se usa tal cual en las pruebas; reducirla se prueba aparte.
vi.mock('../../lib/shrinkImage', () => ({ shrinkImage: vi.fn(async (file) => file) }));

describe('Tournament/Show', () => {
    it('shows the empty state when there is no tournament', () => {
        const wrapper = mount(Show, { props: { tournament: null } });
        expect(wrapper.text()).toContain('No hay torneo activo');
    });

    const registrationProps = (tournament = {}, extra = {}) => ({
        tournament: { id: 1, name: 'Copa X', type: 'official', status: 'registration', swiss_rounds: 3, cut_size: 4, current_round: 0, champion_nickname: null, ...tournament },
        has_tournament_deck: true,
        tournament_deck: { id: 9, name: 'Ofensivo', combos_count: 3 },
        my_entry_id: null,
        entries: [],
        standings: [],
        current_round_matches: [],
        ...extra,
    });
    const button = (wrapper, text) => wrapper.findAll('button').find((b) => b.text() === text);
    const joinForm = async () => {
        const { useForm } = await import('@inertiajs/vue3');
        return useForm.mock.results.map((r) => r.value).findLast((form) => 'payment_proof' in form);
    };
    async function choosePhoto(wrapper, inputId) {
        const input = wrapper.find(`#${inputId}`);
        const file = new File(['x'], 'pago.jpg', { type: 'image/jpeg' });
        Object.defineProperty(input.element, 'files', { value: [file], configurable: true });
        await input.trigger('change');
        await flushPromises();
        return file;
    }

    it('asks for the payment proof when joining an official tournament', async () => {
        const wrapper = mount(Show, { props: registrationProps() });

        await button(wrapper, 'Unirme').trigger('click');
        const dialog = wrapper.find('[role="dialog"]');
        expect(dialog.text()).toContain('Ofensivo');
        expect(dialog.text()).toContain('Comprobante de pago');
        expect(dialog.text()).toContain('obligatorio');
        expect(wrapper.find('#proof-camera').attributes('capture')).toBe('environment');
        expect(wrapper.find('#proof-file').attributes('capture')).toBeUndefined();
        expect(button(wrapper, 'Sí, unirme').attributes('disabled')).toBeDefined();

        const file = await choosePhoto(wrapper, 'proof-camera');
        expect(button(wrapper, 'Sí, unirme').attributes('disabled')).toBeUndefined();

        await button(wrapper, 'Sí, unirme').trigger('click');
        const form = await joinForm();
        expect(form.payment_proof).toBe(file);
        expect(form.post).toHaveBeenCalledWith('/tournament/1/join', expect.objectContaining({ forceFormData: true }));
    });

    it('does not join when the dialog is cancelled', async () => {
        const wrapper = mount(Show, { props: registrationProps() });

        await button(wrapper, 'Unirme').trigger('click');
        await choosePhoto(wrapper, 'proof-file');
        await button(wrapper, 'Cancelar').trigger('click');

        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect((await joinForm()).post).not.toHaveBeenCalled();
    });

    it('lets a player join a clandestine tournament without the photo', async () => {
        const wrapper = mount(Show, { props: registrationProps({ type: 'clandestine' }) });

        await button(wrapper, 'Unirme').trigger('click');
        expect(wrapper.find('[role="dialog"]').text()).toContain('opcional');
        await button(wrapper, 'Sí, unirme').trigger('click');

        expect((await joinForm()).post).toHaveBeenCalledWith('/tournament/1/join', expect.anything());
    });

    it('shows in the list who sent the proof, with a link only when it may be opened', () => {
        const wrapper = mount(Show, {
            props: registrationProps({}, {
                entries: [
                    { id: 1, nickname: 'Pipo', has_payment_proof: true, payment_proof_url: '/tournament/1/entries/1/payment-proof' },
                    { id: 2, nickname: 'Lalo', has_payment_proof: true, payment_proof_url: null },
                    { id: 3, nickname: 'Memo', has_payment_proof: false, payment_proof_url: null },
                ],
            }),
        });

        const cards = wrapper.findAll('[data-test="entry"]');
        expect(cards[0].find('a').attributes('href')).toBe('/tournament/1/entries/1/payment-proof');
        expect(cards[0].text()).toContain('Ver comprobante');
        expect(cards[1].find('a').exists()).toBe(false);
        expect(cards[1].text()).toContain('Comprobante enviado');
        expect(cards[2].text()).toContain('Sin comprobante');
    });

    it('links the proof in the standings once the tournament started, and flags missing ones to admins', async () => {
        const { usePage } = await import('@inertiajs/vue3');
        const standings = [
            { entry_id: 1, nickname: 'Pipo', wins: 1, has_payment_proof: true, payment_proof_url: '/tournament/1/entries/1/payment-proof' },
            { entry_id: 2, nickname: 'Memo', wins: 0, has_payment_proof: false, payment_proof_url: null },
        ];
        const props = registrationProps({ status: 'swiss', current_round: 1 }, { standings });
        const rows = (wrapper) => wrapper.findAll('tbody tr');

        usePage.mockReturnValueOnce({ props: { auth: { user: { is_admin: true } } } });
        const admin = mount(Show, { props: { ...props, can_manage: true } });
        expect(rows(admin)[0].find('a[href="/tournament/1/entries/1/payment-proof"]').text()).toBe('Ver comprobante');
        expect(rows(admin)[1].text()).toContain('Sin comprobante');

        const player = mount(Show, { props: { ...props, standings: [{ ...standings[0], payment_proof_url: null }, standings[1]] } });
        expect(rows(player)[0].find('a').exists()).toBe(false);
        expect(player.text()).not.toContain('Sin comprobante');
    });

    it('disables the join button without a tournament deck', () => {
        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'registration', swiss_rounds: 3, cut_size: 4, current_round: 0, champion_nickname: null },
                has_tournament_deck: false,
                my_entry_id: null,
                entries: [],
                standings: [],
                current_round_matches: [],
            },
        });

        const joinButton = wrapper.findAll('button').find((b) => b.text() === 'Unirme');
        expect(joinButton.attributes('disabled')).toBeDefined();
    });

    it("shows the player's opponent for the current round", () => {
        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'swiss', swiss_rounds: 3, cut_size: 4, current_round: 1, champion_nickname: null },
                has_tournament_deck: true,
                my_entry_id: 5,
                entries: [],
                standings: [],
                current_round_matches: [
                    { id: 10, entry_one_id: 5, entry_one_nickname: 'Yo', entry_two_id: 6, entry_two_nickname: 'Rival', winner_entry_id: null, is_bye: false },
                ],
            },
        });

        expect(wrapper.text()).toContain('Tu duelo esta ronda');
        expect(wrapper.text()).toContain('Rival');
    });

    it('shows every pairing to a player without manage rights, but no report/advance buttons', () => {
        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'swiss', swiss_rounds: 3, cut_size: 4, current_round: 1, champion_nickname: null },
                has_tournament_deck: true,
                my_entry_id: 5,
                entries: [],
                standings: [],
                can_manage: false,
                current_round_matches: [
                    { id: 10, entry_one_id: 5, entry_one_nickname: 'Yo', entry_two_id: 6, entry_two_nickname: 'Rival', winner_entry_id: null, is_bye: false },
                    { id: 11, entry_one_id: 7, entry_one_nickname: 'Otro', entry_two_id: 8, entry_two_nickname: 'Mas', winner_entry_id: null, is_bye: false },
                ],
            },
        });

        expect(wrapper.text()).toContain('Emparejamientos');
        expect(wrapper.text()).toContain('Otro');
        expect(wrapper.text()).toContain('Mas');
        expect(wrapper.text()).not.toContain('gana');
        expect(wrapper.text()).not.toContain('Corregir resultado');
        expect(wrapper.text()).not.toContain('Generar siguiente ronda');
    });

    it('lets a manager report a result for an unplayed match directly, without a confirmation dialog', async () => {
        const { router } = await import('@inertiajs/vue3');
        router.patch.mockClear();

        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'swiss', swiss_rounds: 3, cut_size: 4, current_round: 1, champion_nickname: null },
                has_tournament_deck: true,
                my_entry_id: null,
                entries: [],
                standings: [],
                can_manage: true,
                current_round_matches: [
                    { id: 10, entry_one_id: 5, entry_one_nickname: 'Yo', entry_two_id: 6, entry_two_nickname: 'Rival', winner_entry_id: null, is_bye: false },
                ],
            },
        });

        const winButton = wrapper.findAll('button').find((b) => b.text() === 'Yo gana');
        await winButton.trigger('click');

        expect(router.patch).toHaveBeenCalledWith('/tournament/matches/10', { winner_entry_id: 5 }, expect.any(Object));
    });

    it('lets a manager correct an already-reported result after confirming in the dialog', async () => {
        const { router } = await import('@inertiajs/vue3');
        router.patch.mockClear();

        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'swiss', swiss_rounds: 3, cut_size: 4, current_round: 1, champion_nickname: null },
                has_tournament_deck: true,
                my_entry_id: null,
                entries: [],
                standings: [],
                can_manage: true,
                current_round_matches: [
                    { id: 10, entry_one_id: 5, entry_one_nickname: 'Yo', entry_two_id: 6, entry_two_nickname: 'Rival', winner_entry_id: 5, is_bye: false },
                ],
            },
        });

        const correctToggle = wrapper.findAll('button').find((b) => b.text() === 'Corregir resultado');
        await correctToggle.trigger('click');

        const rivalWinButton = wrapper.findAll('button').find((b) => b.text() === 'Rival gana');
        await rivalWinButton.trigger('click');

        expect(router.patch).not.toHaveBeenCalled();

        const confirmButton = wrapper.findAll('button').find((b) => b.text() === 'Sí, corregir');
        await confirmButton.trigger('click');

        expect(router.patch).toHaveBeenCalledWith('/tournament/matches/10', { winner_entry_id: 6 }, expect.any(Object));
    });

    it('does not correct a result when the correction dialog is cancelled', async () => {
        const { router } = await import('@inertiajs/vue3');
        router.patch.mockClear();

        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'swiss', swiss_rounds: 3, cut_size: 4, current_round: 1, champion_nickname: null },
                has_tournament_deck: true,
                my_entry_id: null,
                entries: [],
                standings: [],
                can_manage: true,
                current_round_matches: [
                    { id: 10, entry_one_id: 5, entry_one_nickname: 'Yo', entry_two_id: 6, entry_two_nickname: 'Rival', winner_entry_id: 5, is_bye: false },
                ],
            },
        });

        const correctToggle = wrapper.findAll('button').find((b) => b.text() === 'Corregir resultado');
        await correctToggle.trigger('click');

        const rivalWinButton = wrapper.findAll('button').find((b) => b.text() === 'Rival gana');
        await rivalWinButton.trigger('click');

        const cancelButtons = wrapper.findAll('button').filter((b) => b.text() === 'Cancelar');
        await cancelButtons[cancelButtons.length - 1].trigger('click');

        expect(router.patch).not.toHaveBeenCalled();
    });

    it('asks a manager to confirm and verify results before generating the next round', async () => {
        const { router } = await import('@inertiajs/vue3');
        router.post.mockClear();

        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'swiss', swiss_rounds: 3, cut_size: 4, current_round: 1, champion_nickname: null },
                has_tournament_deck: true,
                my_entry_id: null,
                entries: [],
                standings: [],
                can_manage: true,
                current_round_matches: [
                    { id: 10, entry_one_id: 5, entry_one_nickname: 'Yo', entry_two_id: 6, entry_two_nickname: 'Rival', winner_entry_id: 5, is_bye: false },
                ],
            },
        });

        const generateButton = wrapper.findAll('button').find((b) => b.text() === 'Generar siguiente ronda');
        await generateButton.trigger('click');

        // The round is not generated until the warning is confirmed.
        expect(router.post).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('Verifica que todos los resultados');

        const confirmButton = wrapper.findAll('button').find((b) => b.text() === 'Sí, siguiente ronda');
        await confirmButton.trigger('click');

        expect(router.post).toHaveBeenCalledWith('/tournament/1/rounds');
    });

    it('does not generate the next round when the warning dialog is cancelled', async () => {
        const { router } = await import('@inertiajs/vue3');
        router.post.mockClear();

        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'swiss', swiss_rounds: 3, cut_size: 4, current_round: 1, champion_nickname: null },
                has_tournament_deck: true,
                my_entry_id: null,
                entries: [],
                standings: [],
                can_manage: true,
                current_round_matches: [
                    { id: 10, entry_one_id: 5, entry_one_nickname: 'Yo', entry_two_id: 6, entry_two_nickname: 'Rival', winner_entry_id: 5, is_bye: false },
                ],
            },
        });

        const generateButton = wrapper.findAll('button').find((b) => b.text() === 'Generar siguiente ronda');
        await generateButton.trigger('click');

        const cancelButton = wrapper.findAll('button').find((b) => b.text() === 'Cancelar');
        await cancelButton.trigger('click');

        expect(router.post).not.toHaveBeenCalled();
    });

    it('shows the champion banner when completed', () => {
        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'completed', swiss_rounds: 3, cut_size: 4, current_round: 3, champion_nickname: 'Ganador' },
                has_tournament_deck: true,
                my_entry_id: 5,
                entries: [],
                standings: [],
                current_round_matches: [],
            },
        });

        expect(wrapper.text()).toContain('Ganador');
    });

    it('reveals the creation form for an admin after clicking "+ Crear un nuevo torneo"', async () => {
        const { usePage } = await import('@inertiajs/vue3');
        usePage.mockReturnValueOnce({ props: { auth: { user: { is_admin: true } } } });

        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'completed', swiss_rounds: 3, cut_size: 4, current_round: 3, champion_nickname: 'Ganador' },
                has_tournament_deck: true,
                my_entry_id: 5,
                entries: [],
                standings: [],
                current_round_matches: [],
                can_create_tournament: true,
            },
        });

        expect(wrapper.text()).toContain('+ Crear un nuevo torneo');
        expect(wrapper.findAll('form').length).toBe(0);

        const toggleButton = wrapper.findAll('button').find((b) => b.text() === '+ Crear un nuevo torneo');
        await toggleButton.trigger('click');

        expect(wrapper.text()).toContain('Crear torneo');
        expect(wrapper.findAll('form').length).toBe(1);
    });

    it('opens the creation form in a modal from a button at the top', async () => {
        const { usePage } = await import('@inertiajs/vue3');
        usePage.mockReturnValueOnce({ props: { auth: { user: { is_admin: true } } } });

        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'completed', swiss_rounds: 3, cut_size: 4, current_round: 3, champion_nickname: 'Ganador' },
                has_tournament_deck: true,
                my_entry_id: 5,
                entries: [],
                standings: [{ entry_id: 5, nickname: 'Ganador', wins: 3, stage: 'Campeón' }],
                current_round_matches: [],
                can_create_tournament: true,
            },
        });

        const text = () => wrapper.text();
        expect(text().indexOf('+ Crear un nuevo torneo')).toBeLessThan(text().indexOf('Ganador'));
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);

        const open = () => wrapper.findAll('button').find((b) => b.text() === '+ Crear un nuevo torneo').trigger('click');
        const dialog = () => wrapper.find('[role="dialog"]');

        // Opens in a modal, and closes with Cancelar, with Escape and by clicking outside.
        await open();
        expect(dialog().attributes('aria-modal')).toBe('true');
        expect(dialog().find('form').exists()).toBe(true);
        expect(dialog().text()).toContain('Rondas suizas');

        await dialog().findAll('button').find((b) => b.text() === 'Cancelar').trigger('click');
        expect(dialog().exists()).toBe(false);

        await open();
        await dialog().trigger('keydown', { key: 'Escape' });
        expect(dialog().exists()).toBe(false);

        await open();
        await wrapper.find('[data-test="create-backdrop"]').trigger('click');
        expect(dialog().exists()).toBe(false);
    });

    it('hides the creation toggle when can_create_tournament is false even for an admin', async () => {
        const { usePage } = await import('@inertiajs/vue3');
        usePage.mockReturnValueOnce({ props: { auth: { user: { is_admin: true } } } });

        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'completed', swiss_rounds: 3, cut_size: 4, current_round: 3, champion_nickname: 'Ganador' },
                has_tournament_deck: true,
                my_entry_id: 5,
                entries: [],
                standings: [],
                current_round_matches: [],
                can_create_tournament: false,
            },
        });

        expect(wrapper.text()).not.toContain('Crear un nuevo torneo');
        expect(wrapper.findAll('form').length).toBe(0);
    });

    it('reveals the edit-tournament form for a manager during registration', async () => {
        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'registration', swiss_rounds: 3, cut_size: 4, current_round: 0, champion_nickname: null },
                has_tournament_deck: true,
                my_entry_id: null,
                entries: [],
                standings: [],
                can_manage: true,
                current_round_matches: [],
            },
        });

        expect(wrapper.findAll('form').length).toBe(0);

        const editToggle = wrapper.findAll('button').find((b) => b.text() === 'Editar torneo');
        await editToggle.trigger('click');

        expect(wrapper.text()).toContain('Guardar cambios');
        expect(wrapper.findAll('form').length).toBe(1);
    });

    it('hides the "Editar torneo" and "Quitar" controls from a player without manage rights', () => {
        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'registration', swiss_rounds: 3, cut_size: 4, current_round: 0, champion_nickname: null },
                has_tournament_deck: true,
                my_entry_id: null,
                entries: [{ id: 1, nickname: 'Jugador1' }],
                standings: [],
                can_manage: false,
                current_round_matches: [],
            },
        });

        expect(wrapper.text()).not.toContain('Editar torneo');
        expect(wrapper.text()).not.toContain('Quitar');
    });

    it('lets a manager remove a participant, sending the reason typed into the dialog', async () => {
        const { router } = await import('@inertiajs/vue3');
        router.visit.mockClear();

        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'registration', swiss_rounds: 3, cut_size: 4, current_round: 0, champion_nickname: null },
                has_tournament_deck: true,
                my_entry_id: null,
                entries: [{ id: 7, nickname: 'Jugador1' }],
                standings: [],
                can_manage: true,
                current_round_matches: [],
            },
        });

        const removeButton = wrapper.findAll('button').find((b) => b.text() === 'Quitar');
        await removeButton.trigger('click');

        expect(wrapper.text()).toContain('Jugador1');

        const reasonInput = wrapper.find('input[type="text"]');
        await reasonInput.setValue('Se salió del torneo');

        const confirmButton = wrapper.findAll('button').find((b) => b.text() === 'Sí, quitar');
        await confirmButton.trigger('click');

        expect(router.visit).toHaveBeenCalledWith('/tournament/1/entries/7', {
            method: 'delete',
            data: { reason: 'Se salió del torneo' },
            preserveScroll: true,
        });
    });

    it('does not remove a participant when the dialog is cancelled', async () => {
        const { router } = await import('@inertiajs/vue3');
        router.visit.mockClear();

        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'registration', swiss_rounds: 3, cut_size: 4, current_round: 0, champion_nickname: null },
                has_tournament_deck: true,
                my_entry_id: null,
                entries: [{ id: 7, nickname: 'Jugador1' }],
                standings: [],
                can_manage: true,
                current_round_matches: [],
            },
        });

        const removeButton = wrapper.findAll('button').find((b) => b.text() === 'Quitar');
        await removeButton.trigger('click');

        const cancelButton = wrapper.findAll('button').find((b) => b.text() === 'Cancelar');
        await cancelButton.trigger('click');

        expect(router.visit).not.toHaveBeenCalled();
    });

    it('shows a "Salir del torneo" button for a registered player and leaves on dialog confirm', async () => {
        const { router } = await import('@inertiajs/vue3');
        router.delete.mockClear();

        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'registration', swiss_rounds: 3, cut_size: 4, current_round: 0, champion_nickname: null },
                has_tournament_deck: true,
                my_entry_id: 5,
                entries: [{ id: 5, nickname: 'Yo' }],
                standings: [],
                current_round_matches: [],
            },
        });

        expect(wrapper.text()).toContain('Ya estás inscrito');

        const leaveButton = wrapper.findAll('button').find((b) => b.text() === 'Salir del torneo');
        await leaveButton.trigger('click');

        expect(router.delete).not.toHaveBeenCalled();

        const confirmButton = wrapper.findAll('button').find((b) => b.text() === 'Sí, salir');
        await confirmButton.trigger('click');

        expect(router.delete).toHaveBeenCalledWith('/tournament/1/leave', { preserveScroll: true });
    });

    it('does not leave the tournament when the dialog is cancelled', async () => {
        const { router } = await import('@inertiajs/vue3');
        router.delete.mockClear();

        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'registration', swiss_rounds: 3, cut_size: 4, current_round: 0, champion_nickname: null },
                has_tournament_deck: true,
                my_entry_id: 5,
                entries: [{ id: 5, nickname: 'Yo' }],
                standings: [],
                current_round_matches: [],
            },
        });

        const leaveButton = wrapper.findAll('button').find((b) => b.text() === 'Salir del torneo');
        await leaveButton.trigger('click');

        const cancelButton = wrapper.findAll('button').find((b) => b.text() === 'Cancelar');
        await cancelButton.trigger('click');

        expect(router.delete).not.toHaveBeenCalled();
    });

    it('shows the standings table for a completed tournament', () => {
        const wrapper = mount(Show, {
            props: {
                tournament: { id: 1, name: 'Copa X', status: 'completed', swiss_rounds: 3, cut_size: 4, current_round: 3, champion_nickname: 'Ganador' },
                has_tournament_deck: true,
                my_entry_id: 5,
                entries: [],
                standings: [
                    { entry_id: 5, nickname: 'Ganador', wins: 3 },
                    { entry_id: 6, nickname: 'Subcampeon', wins: 2 },
                ],
                current_round_matches: [],
            },
        });

        expect(wrapper.text()).toContain('Subcampeon');
    });
});
