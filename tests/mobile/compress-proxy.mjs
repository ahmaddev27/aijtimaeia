// A small compressing reverse proxy for the Lighthouse step only (issue #47). `php artisan serve` sends every byte
// uncompressed and without cache headers, while production sits behind Caddy (gzip/zstd, long cache for hashed assets).
// Measuring against the bare server would score the test stack, not the app, so this proxy adds what Caddy adds.
// It forwards the Host header unchanged, so absolute asset URLs keep pointing at the proxy.
import http from 'node:http';
import { gzipSync } from 'node:zlib';

const TARGET_PORT = Number(process.env.TARGET_PORT ?? 8000);
const LISTEN_PORT = Number(process.env.LISTEN_PORT ?? 8001);
const COMPRESSIBLE = /text\/|javascript|json|xml|svg|font\/(ttf|otf)/i;

function respond(res, upstream, body) {
    const headers = { ...upstream.headers };
    delete headers['content-length'];
    delete headers['transfer-encoding'];

    if (/^\/build\/assets\//.test(res.req.url ?? '')) {
        headers['cache-control'] = 'public, max-age=31536000, immutable';
    }

    const wantsGzip = /gzip/.test(res.req.headers['accept-encoding'] ?? '');
    const compress = wantsGzip && !headers['content-encoding'] && COMPRESSIBLE.test(headers['content-type'] ?? '') && body.length > 512;
    const out = compress ? gzipSync(body) : body;

    if (compress) {
        headers['content-encoding'] = 'gzip';
        headers.vary = 'Accept-Encoding';
    }

    headers['content-length'] = out.length;
    res.writeHead(upstream.statusCode ?? 502, headers);
    res.end(out);
}

http
    .createServer((req, res) => {
        const forward = http.request(
            { host: '127.0.0.1', port: TARGET_PORT, method: req.method, path: req.url, headers: req.headers },
            (upstream) => {
                const chunks = [];
                upstream.on('data', (chunk) => chunks.push(chunk));
                upstream.on('end', () => respond(res, upstream, Buffer.concat(chunks)));
            },
        );
        forward.on('error', () => {
            res.writeHead(502);
            res.end();
        });
        req.pipe(forward);
    })
    .listen(LISTEN_PORT, '127.0.0.1');
