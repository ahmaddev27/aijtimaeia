// NFR-PERF-01 to 04, 06 and 08 under 20 concurrent users (issue #48).
// Runs in CI only (.github/workflows/load.yml) against the production compose stack seeded with fake data.
// Inputs: BASE_URL, LOAD_TEST_PASSWORD, SAMPLE_FILE (JSON written by the workflow from the seeded database).
import http from 'k6/http';
import { check, sleep } from 'k6';
import exec from 'k6/execution';
import { Counter, Rate } from 'k6/metrics';
import { SharedArray } from 'k6/data';

const BASE_URL = __ENV.BASE_URL || 'https://localhost';
const PASSWORD = __ENV.LOAD_TEST_PASSWORD || '';
const USERS = 20;

const sample = new SharedArray('sample', () => [JSON.parse(open(__ENV.SAMPLE_FILE || './sample.json'))])[0];

// A 429 comes from a designed limiter (search 120/min, details 60/min, letter and export guards): counted, never a failure.
const throttled = new Counter('throttled_429');
const unexpected = new Rate('unexpected_errors');
const saved = new Counter('studies_saved');
const letters = new Counter('letters_ok');

// p95 ceilings in ms. The defaults are the production targets of the SRS. The CI gate (load.yml) passes looser ceilings in
// CEILINGS_JSON, because a GitHub runner is not the production server; it judges a pull request against main in the same job.
const SRS_CEILINGS_MS = { national_id: 50, phone: 50, outgoing_number: 50, name_filters: 300, far_page: 300, details: 200, save_study: 300, letter_pdf: 2000 };
const ceilings = Object.assign({}, SRS_CEILINGS_MS, JSON.parse(__ENV.CEILINGS_JSON || '{}'));

// Thresholds only see the intended responses: a 429 has expected_response=false, so it is left out of the timings.
const timed = (endpoint) => `http_req_duration{endpoint:${endpoint},expected_response:true}`;

export const options = {
    noCookiesReset: true, // k6 empties the cookie jar after each iteration; the session must outlive it
    insecureSkipTLSVerify: true, // the stack serves a throw-away local certificate
    scenarios: {
        // Twenty people do not all arrive in the same second: the ramp lets php-fpm grow its worker pool the way it does at the office.
        users: {
            executor: 'ramping-vus',
            startVUs: 1,
            stages: [
                { duration: '30s', target: USERS },
                { duration: __ENV.DURATION || '3m', target: USERS },
            ],
            gracefulRampDown: '30s',
        },
    },
    thresholds: {
        [timed('national_id')]: [`p(95)<${ceilings.national_id}`], // NFR-PERF-01
        [timed('phone')]: [`p(95)<${ceilings.phone}`], // NFR-PERF-01 (an exact index lookup like the national id)
        [timed('outgoing_number')]: [`p(95)<${ceilings.outgoing_number}`], // NFR-PERF-01
        [timed('name_filters')]: [`p(95)<${ceilings.name_filters}`], // NFR-PERF-02
        [timed('far_page')]: [`p(95)<${ceilings.far_page}`], // NFR-PERF-02 (deep paging with a filter)
        [timed('details')]: [`p(95)<${ceilings.details}`], // NFR-PERF-03
        [timed('save_study')]: [`p(95)<${ceilings.save_study}`], // NFR-PERF-04
        [timed('letter_pdf')]: [`p(95)<${ceilings.letter_pdf}`], // NFR-PERF-06
        unexpected_errors: ['rate==0'], // NFR-PERF-08: no unexpected errors under load
        studies_saved: ['count>0'],
        letters_ok: ['count>0'],
    },
};

// A person reads a result before the next action: 1 to 2 s, so 20 users are 20 people and not 20 scripts hammering one runner.
const think = () => sleep(1 + Math.random());
const pick = (list) => list[Math.floor(Math.random() * list.length)];
// A person gets one study a month, so every save takes its own person. The warm-up shares the database of the measured
// run and takes from the other end of the list.
const nextToSave = () => {
    const turn = exec.scenario.iterationInTest;
    return sample.save_persons[__ENV.WARMUP ? sample.save_persons.length - 1 - turn : turn];
};
const username = (vu) => `loadtest${String(vu).padStart(2, '0')}`;
const xsrfToken = () => decodeURIComponent(http.cookieJar().cookiesForURL(`${BASE_URL}/`)['XSRF-TOKEN'][0]);

// One sequential pass before the users arrive fills opcache, as the first visitors of a freshly deployed server would.
export function setup() {
    for (let i = 0; i < 5; i++) {
        http.get(`${BASE_URL}/login`, { tags: { endpoint: 'warmup' } });
    }
}

let signedIn = false; // module state is per VU in k6

function record(res, endpoint) {
    if (res.status === 429) {
        throttled.add(1, { endpoint });
        return false;
    }
    const failed = res.status === 0 || res.status >= 400;
    unexpected.add(failed);
    if (failed) {
        console.error(`unexpected ${res.status} on ${endpoint}`);
    }
    return !failed;
}

function signIn() {
    http.get(`${BASE_URL}/login`, { tags: { endpoint: 'login' } });
    const res = http.post(`${BASE_URL}/login`, JSON.stringify({ username: username(__VU), password: PASSWORD }), {
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
        tags: { endpoint: 'login' },
    });
    if (res.status >= 300) {
        throw new Error(`login failed for ${username(__VU)} with status ${res.status}`);
    }
    signedIn = true;
}

function page(endpoint, path) {
    const res = http.get(`${BASE_URL}${path}`, { tags: { endpoint } });
    if (String(res.url).includes('/login')) {
        // A page that lands on the login form means the session was lost: that is an error, not a fast 200.
        unexpected.add(true);
        console.error(`session lost on ${endpoint} (VU ${__VU}, iteration ${__ITER}), cookies: ${Object.keys(http.cookieJar().cookiesForURL(`${BASE_URL}/`)).join(',')}`);
        signedIn = false;
        return res;
    }
    check(res, { [`${endpoint} is 200`]: (r) => r.status === 200 || r.status === 429 });
    record(res, endpoint);
    return res;
}

// The save answers with a redirect to the new study; a validation failure redirects back, so the target is checked.
function saveStudy(person) {
    const body = {
        person_id: person.id,
        person: { full_name: person.full_name, gender: person.gender, marital_status: person.marital_status },
        task_title: 'مهمة اختبار الحمل',
        sender_type: 'other',
        sender_name: 'جهة اختبار الحمل',
        family_size: 5,
        housing_type: 'owned',
        housing_condition: 'حالة جيدة',
        case_description: 'وصف الحالة لاختبار الحمل',
    };
    const res = http.post(`${BASE_URL}/case-studies`, JSON.stringify(body), {
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
        redirects: 0,
        tags: { endpoint: 'save_study' },
    });
    const match = /\/case-studies\/(\d+)$/.exec(res.headers.Location || '');
    if (res.status === 429) {
        throttled.add(1, { endpoint: 'save_study' });
        return null;
    }
    unexpected.add(match === null);
    if (match === null) {
        console.error(`save answered ${res.status}: ${String(res.body).slice(0, 400)}`);
        return null;
    }
    saved.add(1);
    return match[1];
}

function downloadLetter(studyId) {
    const res = http.get(`${BASE_URL}/case-studies/${studyId}/letter`, { tags: { endpoint: 'letter_pdf' } });
    if (record(res, 'letter_pdf')) {
        check(res, { 'letter is a PDF': (r) => String(r.headers['Content-Type']).includes('application/pdf') });
        letters.add(1);
    }
}

export default function () {
    if (!signedIn) {
        signIn();
    }
    const person = pick(sample.persons);
    const study = pick(sample.studies);

    page('national_id', `/persons?q=${person.national_id}`);
    think();
    page('phone', `/persons?q=${person.phone_primary}`);
    think();
    page('name_filters', `/persons?q=${encodeURIComponent(person.name_query)}&governorate_id=${person.governorate_id}`);
    think();
    page('far_page', `/persons?governorate_id=${person.governorate_id}&page=${100 + Math.floor(Math.random() * 300)}`);
    think();
    page('details', `/persons/${person.id}`);
    think();
    page('outgoing_number', `/disbursements?number=${study.outgoing_number}/${study.outgoing_year}`);
    think();
    const studyId = saveStudy(nextToSave());
    if (studyId !== null) {
        think();
        downloadLetter(studyId);
    }
    sleep(3);
}
