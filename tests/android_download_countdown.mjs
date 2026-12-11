import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../public/web/android-download.js', import.meta.url), 'utf8');

function load() {
    let now = 0;
    let clicks = 0;
    let listener;
    let nextTimer = 0;
    const timers = new Map();
    const countdown = { hidden: true };
    const seconds = { textContent: '5' };
    const status = {};
    const link = {
        textContent: 'Télécharger maintenant',
        addEventListener(event, callback) {
            assert.equal(event, 'click');
            listener = callback;
        },
        click() {
            clicks++;
            listener();
        },
    };
    const nodes = {
        'android-download': link,
        'download-countdown': countdown,
        'download-seconds': seconds,
        'download-status': status,
    };
    function timer(callback, delay, repeat = false) {
        const id = ++nextTimer;
        timers.set(id, { callback, at: now + delay, repeat, delay });
        return id;
    }
    runInNewContext(script, {
        document: { getElementById: id => nodes[id] },
        performance: { now: () => now },
        window: {
            setTimeout: timer,
            setInterval: (callback, delay) => timer(callback, delay, true),
            clearTimeout: id => timers.delete(id),
            clearInterval: id => timers.delete(id),
        },
    });

    return {
        link, countdown, seconds, status,
        get clicks() { return clicks; },
        advance(until) {
            while (true) {
                const due = [...timers].filter(([, value]) => value.at <= until)
                    .sort(([, a], [, b]) => a.at - b.at)[0];
                if (!due) break;
                const [id, value] = due;
                now = value.at;
                if (value.repeat) value.at += value.delay;
                else timers.delete(id);
                value.callback();
            }
            now = until;
        },
    };
}

const automatic = load();
assert.equal(automatic.countdown.hidden, false);
automatic.advance(4999);
assert.equal(automatic.clicks, 0);
assert.equal(automatic.seconds.textContent, 1);
automatic.advance(5000);
assert.equal(automatic.clicks, 1);
assert.equal(automatic.countdown.hidden, true);
assert.equal(automatic.link.textContent, 'Relancer le téléchargement');
assert.match(automatic.status.textContent, /Téléchargement demandé/);
automatic.advance(30000);
assert.equal(automatic.clicks, 1);
automatic.link.click();
assert.equal(automatic.clicks, 2);

const manual = load();
manual.advance(1000);
manual.link.click();
manual.advance(30000);
assert.equal(manual.clicks, 1);
assert.equal(manual.countdown.hidden, true);
console.log('Android download: 11 JavaScript assertions passed.');
