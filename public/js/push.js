$(function () {
    //push notifications of this device: switched on and off in the profile, off after the logout
    function subscription() {
        if (!('serviceWorker' in navigator)) return Promise.resolve(null);

        return navigator.serviceWorker.getRegistration().then(function (registration) {
            return registration && registration.pushManager ? registration.pushManager.getSubscription() : null;
        });
    }

    //the server forgets the device on its own, here only the browser does. Never keep anybody from the logout.
    $(document).on('click', 'a[href$="/logout"]', function (event) {
        if (event.ctrlKey || event.metaKey || event.shiftKey) return;

        event.preventDefault();
        var href = this.href;
        var unsubscribed = subscription().then(function (current) {
            return current && current.unsubscribe();
        }).catch(function () {});
        var timeout = new Promise(function (resolve) { setTimeout(resolve, 1500); });
        Promise.race([unsubscribed, timeout]).then(function () { window.location.href = href; });
    });

    var box = $('#push-device');
    if (!box.length) return;

    var buttons = box.find('button');

    var otherDevices = +box.attr('data-devices');

    //a button with its state (on, off) or another hint
    function show(name) {
        box.attr('data-state', name === 'off' ? 'active' : 'inactive').toggleClass('push-nowhere', name !== 'off' && !otherDevices);
        box.find('[data-action], [data-hint]').prop('hidden', true).filter('[data-action="' + name + '"], [data-hint="' + name + '"]').prop('hidden', false);
    }

    function send(method, url, data) {
        return fetch(url, {
            method: method,
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': box.attr('data-token') },
            body: JSON.stringify(data)
        }).then(function (response) {
            if (!response.ok) throw new Error(response.status);
            return response.json();
        });
    }

    function applicationServerKey() {
        var text = atob(box.attr('data-key').replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from(text, function (character) { return character.charCodeAt(0); });
    }

    function switchOn() {
        //has to be the first step: browsers only ask directly after the tap
        return Notification.requestPermission().then(function (permission) {
            if (permission !== 'granted') return permission === 'denied' ? 'denied' : 'on';

            //never ready if the service worker could not be registered
            var timeout = new Promise(function (resolve, reject) { setTimeout(reject, 10000); });

            return Promise.race([navigator.serviceWorker.ready, timeout]).then(function (registration) {
                return registration.pushManager.getSubscription().then(function (old) {
                    //an old one can belong to another user or another key
                    return old && old.unsubscribe();
                }).then(function () {
                    return registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: applicationServerKey() });
                });
            }).then(function (current) {
                return send('POST', box.attr('data-url'), current.toJSON());
            }).then(function () { return 'off'; });
        });
    }

    function switchOff() {
        return subscription().then(function (current) {
            if (!current) return;

            return send('DELETE', box.attr('data-url'), { endpoint: current.endpoint }).then(function () { return current.unsubscribe(); });
        }).then(function () { return 'on'; });
    }

    buttons.on('click', function () {
        var action = $(this).attr('data-action');
        buttons.prop('disabled', true);
        (action === 'on' ? switchOn() : switchOff()).then(show, function () {
            show(action);
            box.find('[data-hint="error"]').prop('hidden', false);
        }).then(function () { buttons.prop('disabled', false); });
    });

    if (!window.matchMedia('(display-mode: standalone)').matches && !navigator.standalone) {
        show('install');
    } else if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        show('unsupported');
    } else if (Notification.permission === 'denied') {
        show('denied');
    } else {
        subscription().then(function (current) {
            return current ? send('POST', box.attr('data-check-url'), { endpoint: current.endpoint }) : { active: false };
        }).then(function (state) {
            if (state.active) otherDevices--;
            show(state.active ? 'off' : 'on');
        }, function () { show('on'); });
    }
});
