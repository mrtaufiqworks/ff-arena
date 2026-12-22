// Independent QR decoder used by the test-suite (jsQR + a minimal PNG reader via zlib).
import fs from 'node:fs';
import zlib from 'node:zlib';
import jsQR from 'jsqr';

const buf = fs.readFileSync(process.argv[2]);
let pos = 8, width = 0, height = 0, colorType = 0, idat = [];
while (pos < buf.length) {
    const len = buf.readUInt32BE(pos); const type = buf.toString('ascii', pos + 4, pos + 8);
    const data = buf.subarray(pos + 8, pos + 8 + len);
    if (type === 'IHDR') { width = data.readUInt32BE(0); height = data.readUInt32BE(4); colorType = data[9]; }
    if (type === 'IDAT') idat.push(data);
    pos += 12 + len;
}
const raw = zlib.inflateSync(Buffer.concat(idat));
const bpp = { 0: 1, 2: 3, 3: 1, 4: 2, 6: 4 }[colorType];
const stride = width * bpp;
const out = new Uint8ClampedArray(width * height * 4);
let prev = Buffer.alloc(stride);
for (let y = 0; y < height; y++) {
    const f = raw[y * (stride + 1)]; const line = Buffer.from(raw.subarray(y * (stride + 1) + 1, (y + 1) * (stride + 1)));
    for (let x = 0; x < stride; x++) {
        const a = x >= bpp ? line[x - bpp] : 0, b = prev[x], c = x >= bpp ? prev[x - bpp] : 0;
        if (f === 1) line[x] = (line[x] + a) & 255;
        else if (f === 2) line[x] = (line[x] + b) & 255;
        else if (f === 3) line[x] = (line[x] + ((a + b) >> 1)) & 255;
        else if (f === 4) { const p = a + b - c, pa = Math.abs(p - a), pb = Math.abs(p - b), pc = Math.abs(p - c); line[x] = (line[x] + (pa <= pb && pa <= pc ? a : pb <= pc ? b : c)) & 255; }
    }
    for (let x = 0; x < width; x++) {
        const i = (y * width + x) * 4; const v = colorType === 0 || colorType === 3 ? line[x] : null;
        out[i] = v ?? line[x * bpp]; out[i + 1] = v ?? line[x * bpp + 1]; out[i + 2] = v ?? line[x * bpp + 2]; out[i + 3] = 255;
    }
    prev = line;
}
const r = jsQR(out, width, height);
process.stdout.write(r ? r.data : 'NO_QR');
