import $ from '../app.js';

$('#users').prop('disabled', $('#allUsers').is(':checked'));

$('#allUsers').on('change', (event) => {
    let elem = $(event.target);

    $('#users').prop('disabled', elem.is(':checked'));
});

$('#mailer-form').on('submit', (event) => {
    const everyone = $('#allUsers').prop('checked');
    let users = $('#users').select2('data');

    if (users.length === 0 && !everyone) {
        alert('Pick at least one player, or tick "Send to every player".');
        event.preventDefault();
        return;
    }

    if (everyone) {
        const count = Number(event.currentTarget.dataset.playerCount || 0).toLocaleString();
        if (!confirm(`Send this message to every player (${count})?`)) {
            event.preventDefault();
        }
    }
});
