{{-- A plain script, so the function exists before app.js starts Alpine --}}
<script>
    window.gameEventEditor = (state, options) => {
        let nextUid = 1;
        const uid = (row) => ({ ...row, uid: nextUid++ });
        const page = (row) => uid({
            id: null, set_item_id: null, character: null, title: {}, open: false, search: '', results: [], replace: null, ...row,
            tiers: (row.tiers ?? []).map(uid),
        });
        // Pages without the things only this page needs, as they are sent and compared
        const plain = (state) => JSON.stringify({
            ...state,
            // "None" of a select is an empty text
            decoration: state.decoration || null,
            pages: state.pages.map(({ id, set_item_id, character, title, tiers }) => ({
                id, title, set_item_id: set_item_id || null, character: character || null,
                tiers: tiers.map(({ id, reward_type, reward_id, amount, required_xp }) => ({ id, reward_type, reward_id, amount, required_xp })),
            })),
            challenges: state.challenges.map(({ id, blueprint_path, faction, completion_value }) => ({ id, blueprint_path, faction, completion_value })),
        });

        return {
            options,
            state: { ...state, pages: state.pages.map(page), challenges: state.challenges.map(uid) },
            sets: Object.fromEntries(options.sets.map((set) => [set.id, set])),
            language: 'en',
            setFilter: '',
            picked: [],
            fillCurrency: true,
            xpForAll: state.pages[0]?.tiers[0]?.required_xp || 1000,
            drag: null,
            original: '',
            saving: false,
            error: '',

            init() {
                this.original = plain(this.state);
            },

            get dirty() { return this.original !== '' && plain(this.state) !== this.original },
            get tierCount() { return this.state.pages.reduce((sum, page) => sum + page.tiers.length, 0) },
            get perPage() { return this.options.limits[this.state.type] },
            get usedSets() { return this.state.pages.map((page) => page.set_item_id).filter(Boolean) },
            get usedItems() { return this.state.pages.flatMap((page) => page.tiers).map((tier) => tier.reward_id) },
            get filteredSets() {
                const filter = this.setFilter.trim().toLowerCase();
                return this.options.sets.filter((set) => !filter || this.setLabel(set).toLowerCase().includes(filter));
            },
            get totalXp() { return this.state.pages.flatMap((page) => page.tiers).reduce((sum, tier) => sum + (Number(tier.required_xp) || 0), 0) },
            get matchesNeeded() { return Math.ceil(this.totalXp / this.options.estimate.average) },
            get eventDays() {
                // Once it runs, what is left of it counts, like in the warning of the page
                const from = this.started ? Date.now() : new Date(this.state.starts_at);
                const days = (new Date(this.state.ends_at) - from) / 86400000;
                return days > 0 ? days : 0;
            },
            get started() { return new Date(this.state.starts_at) < Date.now() },

            setLabel(set) { return [set.name, this.options.characters[set.character]].filter(Boolean).join(', ') },
            pageTitle(page) { return page.title.en || this.sets[page.set_item_id]?.name || 'Page without a title' },
            // XP over the whole track at which the reward unlocks
            xpAt(p, t) { return this.state.pages.flatMap((page) => page.tiers).slice(0, this.position(p, t)).reduce((sum, tier) => sum + (Number(tier.required_xp) || 0), 0) },
            position(p, t) { return this.state.pages.slice(0, p).reduce((sum, page) => sum + page.tiers.length, 0) + t + 1 },

            addPage(row) { this.state.pages.push(page(row)) },
            removePage(p) {
                if (this.state.pages[p].tiers.length === 0 || confirm('Remove the page "' + this.pageTitle(this.state.pages[p]) + '" with its rewards?')) this.state.pages.splice(p, 1);
            },
            movePage(p, by) { this.state.pages.splice(p + by, 0, ...this.state.pages.splice(p, 1)) },

            // Iron, Blood Cells, Ink Cells in turn, over the whole track
            nextCurrency() {
                const ids = ['CurrencyA', 'CurrencyB', 'CurrencyC'];
                const count = this.state.pages.flatMap((page) => page.tiers).filter((tier) => tier.reward_type === 'currency').length;
                const id = ids[count % 3];
                return { id: null, reward_type: 'currency', reward_id: id, amount: { CurrencyA: 1500, CurrencyB: 1000, CurrencyC: 500 }[id], required_xp: this.tierXp(), claims: 0 };
            },
            tierXp() { return this.state.type === 'xp' ? (Number(this.xpForAll) || 1000) : 0 },
            itemRow(item) { return { id: null, reward_type: 'inventory', reward_id: item.id, amount: 1, required_xp: this.tierXp(), name: item.name, quality: item.quality, slot: item.slot, character: item.character, claims: 0 } },
            // Adds the reward as a new tier at the end of the page, or puts it on the tier that is being changed
            place(page, row) {
                const tier = page.tiers.find((tier) => tier.uid === page.replace);
                if (tier) {
                    const { reward_type, reward_id, amount, name, quality, slot, character } = row;
                    Object.assign(tier, { reward_type, reward_id, amount, name, quality, slot, character });
                } else {
                    page.tiers.push(uid(row));
                }
                // The first item decides who stands on a page that has no character yet
                if (!page.character && row.character) page.character = row.character;
                // An emblem is for everybody, so somebody has to show it
                if (!page.character && row.slot === 'Emblem' && !page.tiers.some((tier) => tier.slot === 'Weapon')) page.character = this.options.emblemCharacter;
                page.replace = null;
                page.search = '';
                page.results = [];
            },
            placeEmblem(page, id) {
                const emblem = this.options.emblems.find((emblem) => emblem.id === id);
                if (emblem) this.place(page, this.itemRow(emblem));
            },
            // "for Fog", when the item is not for the character of its page
            wearer(page, item) { return item.character && item.character !== page.character ? 'for ' + this.options.characters[item.character] : null },
            removeTier(page, t) {
                if (page.replace === page.tiers[t].uid) page.replace = null;
                page.tiers.splice(t, 1);
            },
            // Over the page borders too
            moveTier(p, t, by) {
                const tiers = this.state.pages[p].tiers;
                const [tier] = tiers.splice(t, 1);
                if (t + by >= 0 && t + by <= tiers.length) return tiers.splice(t + by, 0, tier);
                const other = this.state.pages[p + by].tiers;
                by < 0 ? other.push(tier) : other.unshift(tier);
                if (this.state.pages[p].replace === tier.uid) this.state.pages[p].replace = null;
            },
            replacedPosition(p) { return this.position(p, this.state.pages[p].tiers.findIndex((tier) => tier.uid === this.state.pages[p].replace)) },
            missingPieces(page) {
                const used = page.tiers.map((tier) => tier.reward_id);
                return (this.sets[page.set_item_id]?.pieces ?? []).filter((piece) => !used.includes(piece.id));
            },
            addPicked() {
                this.picked.forEach((id) => {
                    const set = this.sets[id];
                    this.addPage({ set_item_id: id, character: set.character });
                    const added = this.state.pages[this.state.pages.length - 1];
                    set.pieces.forEach((piece, i) => {
                        if (i > 0 && this.fillCurrency) added.tiers.push(uid(this.nextCurrency()));
                        added.tiers.push(uid(this.itemRow(piece)));
                    });
                });
                this.picked = [];
            },
            async searchItems(page) {
                const term = page.search.trim();
                if (term.length < 2) return page.results = [];
                const response = await fetch(this.options.itemsUrl + '?term=' + encodeURIComponent(term), { headers: { Accept: 'application/json' } });
                const results = response.ok ? await response.json() : [];
                // Typed on in the meantime
                if (page.search.trim() === term) page.results = results;
            },
            setAllXp() { this.state.pages.forEach((page) => page.tiers.forEach((tier) => { tier.required_xp = this.options.live && tier.id ? Math.min(tier.required_xp, this.xpForAll) : this.xpForAll })) },

            // The dragged reward moves along under the pointer
            dragOver(p, t = null) {
                if (!this.drag || this.options.live) return;
                const from = this.state.pages.findIndex((page) => page.tiers.some((tier) => tier.uid === this.drag.uid));
                const at = this.state.pages[from].tiers.findIndex((tier) => tier.uid === this.drag.uid);
                if (t === null) {
                    if (from === p) return;
                    t = this.state.pages[p].tiers.length;
                }
                if (from === p && at === t) return;
                const [tier] = this.state.pages[from].tiers.splice(at, 1);
                this.state.pages[p].tiers.splice(t, 0, tier);
            },
            drop() { this.drag = null },

            challengeOption(challenge) { return this.options.challenges.find((option) => option.path === challenge.blueprint_path) },
            challengePicked(challenge) {
                const option = this.challengeOption(challenge);
                challenge.completion_value = option.goal;
                if (!option.factions.includes(challenge.faction)) challenge.faction = option.factions[0];
            },
            addChallenge() {
                const used = this.state.challenges.map((challenge) => challenge.blueprint_path);
                const option = this.options.challenges.find((o) => o.proven && !used.includes(o.path)) ?? this.options.challenges[0];
                this.state.challenges.push(uid({ id: null, blueprint_path: option.path, faction: option.factions[0], completion_value: option.goal }));
            },
            moveChallenge(c, by) { this.state.challenges.splice(c + by, 0, ...this.state.challenges.splice(c, 1)) },

            discard() {
                this.original = plain(this.state);
                location.reload();
            },
            async save() {
                this.saving = true;
                this.error = '';
                try {
                    const response = await fetch(this.options.saveUrl, {
                        method: 'PUT',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                        body: plain(this.state),
                    });
                    const data = await response.json().catch(() => ({}));
                    if (response.ok) return location.assign(data.reload);
                    this.error = data.errors ? [...new Set(Object.values(data.errors).flat())].slice(0, 5).join('\n') : (data.message || 'The event could not be saved (error ' + response.status + ').');
                } catch (e) {
                    this.error = 'The event could not be saved. Check the connection and try again.';
                }
                this.saving = false;
            },
        };
    };
</script>
