import http from 'k6/http';
import exec from 'k6/execution';
import { Counter, Rate, Trend } from 'k6/metrics';

const rate = integer('RATE', 40);
const seconds = integer('SECONDS', 300);
const vus = integer('VUS', 100);
const profile = __ENV.PROFILE || 'mixed';
const mode = __ENV.MODE || 'smoke';
const phase = __ENV.PHASE || 'measure';
const run = __ENV.RUN_ID;
const origin = __ENV.ORIGIN;
if (!run || !/^[A-Za-z0-9_-]{1,42}$/.test(run)
    || !/^http:\/\/(127\.0\.0\.1|localhost|10\.[0-9.]+|192\.168\.[0-9.]+|172\.(1[6-9]|2[0-9]|3[01])\.[0-9.]+):[0-9]+$/.test(origin || '')
    || !['read', 'mixed'].includes(profile) || !['smoke', 'trial'].includes(mode)
    || !['warm', 'measure'].includes(phase) || (mode === 'trial' && seconds !== (phase === 'warm' ? 60 : 300))
    || !__ENV.SUMMARY) {
    throw new Error('Set private ORIGIN with port, RUN_ID and SUMMARY; use PROFILE=read|mixed, MODE=smoke|trial, PHASE=warm|measure.');
}

function integer(name, fallback) {
    const value = Number(__ENV[name] || fallback);
    if (!Number.isSafeInteger(value) || value < 1) throw new Error(name + ' must be a positive integer');
    return value;
}

const valid = new Rate('contract_ok');
const accepted = new Counter('accepted');
const committed = new Counter('reservation_ack');
const attempts = new Counter('attempts');
const outsideBudget = new Counter('outside_budget');
const expectedWrites = new Counter('expected_writes');
const readDuration = new Trend('read_http_duration', true);
const writeDuration = new Trend('write_http_duration', true);

export const options = {
    discardResponseBodies: false,
    maxRedirects: 0,
    scenarios: { scope: {
        executor: 'constant-arrival-rate', rate, timeUnit: '1s',
        duration: seconds + 's', preAllocatedVUs: vus, maxVUs: vus, gracefulStop: '3s',
    }},
    thresholds: {
        contract_ok: ['rate>0.99'],
        http_req_duration: ['p(95)<100', 'p(99)<250'],
        http_req_failed: ['rate<0.01'],
        dropped_iterations: ['count==0'],
    },
    summaryTrendStats: ['avg', 'med', 'p(95)', 'p(99)', 'max'],
};

export default function () {
    const n = exec.scenario.iterationInTest;
    // Do not dispatch beyond the declared budget if the scheduler starts boundary iterations.
    outsideBudget.add(n >= rate * seconds ? 1 : 0);
    if (n >= rate * seconds) return;
    const selector = n % 20;
    const id = 1 + ((n * 7919) % 10000);
    const after = (n * 37) % 9981;
    const key = run + '-' + phase + '-' + n;
    const write = profile === 'mixed' && selector === 19;
    const detail = selector >= 16 && !write;
    const route = write ? 'reserve' : detail ? 'detail' : 'list';
    const params = { timeout: '2s', tags: { name: route } };
    attempts.add(1, { route });
    expectedWrites.add(write ? 1 : 0);
    const res = write
        ? http.post(origin + '/reservations', JSON.stringify({ product_id: id, qty: 1 }), {
            ...params, headers: { 'Content-Type': 'application/json', 'Idempotency-Key': key },
        })
        : http.get(origin + (detail ? '/products/' + id : '/products?after=' + after), params);
    (write ? writeDuration : readDuration).add(res.timings.duration);
    let ok = false;
    try {
        const obj = res.json();
        ok = /^application\/json(?:;|$)/i.test(res.headers['Content-Type'] || '') && (write
            ? res.status === 201 && obj.key === key && obj.product_id === id && obj.qty === 1
            : res.status === 200 && (detail
                ? product(obj, id)
                : Array.isArray(obj.items) && obj.items.length === 20 && obj.items.every((p, i) => product(p, after + i + 1))));
    } catch (_) { /* malformed or missing response is a failed operation */ }
    valid.add(ok, { route });
    accepted.add(ok ? 1 : 0, { route });
    committed.add(write && ok ? 1 : 0);
}

function product(x, id) {
    return x && x.id === id && x.price_cents === 1000 + id && Number.isInteger(x.stock) && x.stock >= 0;
}

export function handleSummary(data) {
    return { [__ENV.SUMMARY]: JSON.stringify({ mode, phase, run, profile, seconds, rate, vus, data }, null, 2) + '\n' };
}
