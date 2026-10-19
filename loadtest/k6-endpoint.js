// بیشینهٔ توان یک endpoint، بدون مکث: k6 run -e PATH_=/brand -e VUS=50
import http from 'k6/http';
const U = (__ENV.BASE || 'http://host.docker.internal:18200') + '/api/v1/shop' + (__ENV.EP || '/brand');
export const options = { vus: Number(__ENV.VUS || 50), duration: __ENV.DUR || '15s', summaryTrendStats: ['avg', 'med', 'p(95)'] };
export default function () { http.get(U, { headers: { Accept: 'application/json', 'X-Forwarded-For': `10.${__VU % 250}.${__ITER % 250}.${(__VU * 7 + __ITER) % 250}` } }); }
