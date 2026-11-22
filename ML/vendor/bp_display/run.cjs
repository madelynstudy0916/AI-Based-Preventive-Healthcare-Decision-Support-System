// CarePulse local adapter. Images arrive on stdin, never as paths or logs.
'use strict';
const fs = require('node:fs');
const ocr = require('./ocr.js');

function rowValue(row) {
    if (!row || !Array.isArray(row.digits) || row.digits.length < 1 || row.digits.length > 3) return null;
    if (row.digits.length > 1 && row.digits[0].value === 0) return null;
    for (const digit of row.digits) {
        if (!Number.isInteger(digit.value) || digit.value < 0 || digit.value > 9 || digit.nnClass !== digit.value) return null;
        // A complete segment pattern must corroborate the classifier. When
        // segments are incomplete, require stronger classifier evidence.
        const hasPattern = digit.segValue !== null && digit.segValue !== undefined;
        if (hasPattern && digit.segValue !== digit.value) return null;
        if (!(digit.nnProb >= (hasPattern ? 0.70 : 0.90))) return null;
    }
    const value = Number(row.digits.map(digit => digit.value).join(''));
    return Number.isInteger(value) && value >= 0 && value <= 400 ? value : null;
}

function display(header, pixels) {
    const { width, height } = header;
    if (!Number.isInteger(width) || !Number.isInteger(height) || width < 1 || height < 1
        || width * height > 24000000 || pixels.length !== width * height * 3) throw new Error('Invalid image');
    const rgba = new Uint8ClampedArray(width * height * 4);
    for (let i = 0; i < width * height; i++) {
        rgba[i * 4] = pixels[i * 3]; rgba[i * 4 + 1] = pixels[i * 3 + 1];
        rgba[i * 4 + 2] = pixels[i * 3 + 2]; rgba[i * 4 + 3] = 255;
    }
    const lcd = header.localized === true ? { x: 0, y: 0, w: width, h: height } : undefined;
    const variants = [500, 560].map(processingSize => {
        const result = ocr.recognize({ width, height, data: rgba }, { processingSize, noRetries: true, lcd });
        return (result.debug?.read || [null, null, null]).map(rowValue);
    });
    const ambiguous = [0, 1].some(i => variants[0][i] !== null && variants[1][i] !== null && variants[0][i] !== variants[1][i]);
    if (ambiguous) return { status: 'ambiguous' };
    const values = variants[0].map((value, i) => value !== null && value === variants[1][i] ? value : null);
    if (values[0] === null || values[1] === null) return { status: 'unreadable' };
    return { status: 'ok', systolic: values[0], diastolic: values[1], pulse: values[2] };
}

function digits(header, pixels) {
    const net = ocr.getNet();
    const [width, height] = net.meta.crop;
    const count = header.count, size = width * height;
    if (!Number.isInteger(count) || count < 1 || count > 10000 || pixels.length !== count * size) throw new Error('Invalid digit batch');
    const results = [];
    for (let i = 0; i < count; i++) {
        const probabilities = Array.from(net.predict(pixels.subarray(i * size, (i + 1) * size)));
        let label = 0;
        for (let j = 1; j < probabilities.length; j++) if (probabilities[j] > probabilities[label]) label = j;
        results.push({ digit: label === 10 ? null : label, confidence: probabilities[label] });
    }
    return { digits: results };
}

try {
    const input = fs.readFileSync(0), newline = input.indexOf(10);
    if (newline < 0 || newline > 1024) throw new Error('Invalid header');
    const header = JSON.parse(input.subarray(0, newline).toString('utf8'));
    const pixels = input.subarray(newline + 1);
    process.stdout.write(JSON.stringify(header.mode === 'digits' ? digits(header, pixels) : display(header, pixels)));
} catch {
    process.stderr.write('Local display reader failed.\n');
    process.exitCode = 1;
}
