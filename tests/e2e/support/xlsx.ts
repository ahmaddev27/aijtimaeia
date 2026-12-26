import zlib from 'node:zlib';

const CRC_TABLE = Array.from({ length: 256 }, (_, n) => {
    let c = n;

    for (let k = 0; k < 8; k++) {
        c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
    }

    return c >>> 0;
});

function crc32(data: Buffer): number {
    let crc = 0xffffffff;

    for (const byte of data) {
        crc = CRC_TABLE[(crc ^ byte) & 0xff] ^ (crc >>> 8);
    }

    return (crc ^ 0xffffffff) >>> 0;
}

function escapeXml(value: string): string {
    return value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function columnLetter(index: number): string {
    return String.fromCharCode(65 + index);
}

function sheetXml(rows: string[][]): string {
    const body = rows
        .map((cells, r) => {
            const cols = cells
                .map(
                    (cell, c) =>
                        `<c r="${columnLetter(c)}${r + 1}" t="inlineStr"><is><t>${escapeXml(cell)}</t></is></c>`,
                )
                .join('');

            return `<row r="${r + 1}">${cols}</row>`;
        })
        .join('');

    return `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>${body}</sheetData></worksheet>`;
}

function zipFiles(files: Record<string, string>): Buffer {
    const locals: Buffer[] = [];
    const central: Buffer[] = [];
    let offset = 0;

    for (const [name, text] of Object.entries(files)) {
        const nameBuffer = Buffer.from(name);
        const raw = Buffer.from(text);
        const data = zlib.deflateRawSync(raw);
        const crc = crc32(raw);
        const local = Buffer.alloc(30);
        local.writeUInt32LE(0x04034b50, 0);
        local.writeUInt16LE(20, 4);
        local.writeUInt16LE(8, 8);
        local.writeUInt32LE(crc, 14);
        local.writeUInt32LE(data.length, 18);
        local.writeUInt32LE(raw.length, 22);
        local.writeUInt16LE(nameBuffer.length, 26);
        locals.push(local, nameBuffer, data);

        const entry = Buffer.alloc(46);
        entry.writeUInt32LE(0x02014b50, 0);
        entry.writeUInt16LE(20, 4);
        entry.writeUInt16LE(20, 6);
        entry.writeUInt16LE(8, 10);
        entry.writeUInt32LE(crc, 16);
        entry.writeUInt32LE(data.length, 20);
        entry.writeUInt32LE(raw.length, 24);
        entry.writeUInt16LE(nameBuffer.length, 28);
        entry.writeUInt32LE(offset, 42);
        central.push(entry, nameBuffer);
        offset += local.length + nameBuffer.length + data.length;
    }

    const directory = Buffer.concat(central);
    const end = Buffer.alloc(22);
    end.writeUInt32LE(0x06054b50, 0);
    end.writeUInt16LE(central.length / 2, 8);
    end.writeUInt16LE(central.length / 2, 10);
    end.writeUInt32LE(directory.length, 12);
    end.writeUInt32LE(offset, 16);

    return Buffer.concat([...locals, directory, end]);
}

/** A minimal one-sheet xlsx (text cells only), built at test time so no workbook is ever committed. */
export function buildXlsx(sheetName: string, rows: string[][]): Buffer {
    return zipFiles({
        '[Content_Types].xml':
            '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
        '_rels/.rels':
            '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml': `<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="${escapeXml(sheetName)}" sheetId="1" r:id="rId1"/></sheets></workbook>`,
        'xl/_rels/workbook.xml.rels':
            '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
        'xl/worksheets/sheet1.xml': sheetXml(rows),
    });
}

/** The files of a zip by name, read through its central directory. */
function unzipFiles(zip: Buffer): Map<string, string> {
    const end = zip.lastIndexOf(Buffer.from([0x50, 0x4b, 0x05, 0x06]));
    const files = new Map<string, string>();
    let at = zip.readUInt32LE(end + 16);

    for (let left = zip.readUInt16LE(end + 10); left > 0; left--) {
        const nameLength = zip.readUInt16LE(at + 28);
        const local = zip.readUInt32LE(at + 42);
        const start =
            local +
            30 +
            zip.readUInt16LE(local + 26) +
            zip.readUInt16LE(local + 28);
        const data = zip.subarray(start, start + zip.readUInt32LE(at + 20));
        const raw =
            zip.readUInt16LE(at + 10) === 8 ? zlib.inflateRawSync(data) : data;

        files.set(
            zip.toString('utf8', at + 46, at + 46 + nameLength),
            raw.toString('utf8'),
        );
        at +=
            46 +
            nameLength +
            zip.readUInt16LE(at + 30) +
            zip.readUInt16LE(at + 32);
    }

    return files;
}

function unescapeXml(value: string): string {
    return value
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/&quot;/g, '"')
        .replace(/&#0?39;/g, "'")
        .replace(/&amp;/g, '&');
}

/** The text of every `<t>` run of a piece of sheet XML. */
function textOf(xml: string): string {
    const runs = [...xml.matchAll(/<t(?:\s[^>]*)?>([\s\S]*?)<\/t>/g)];

    return unescapeXml(runs.map((run) => run[1]).join(''));
}

function cellText(attributes: string, body: string, shared: string[]): string {
    if (attributes.includes('t="inlineStr"')) {
        return textOf(body);
    }

    const value = body.match(/<v>([\s\S]*?)<\/v>/)?.[1] ?? '';

    return attributes.includes('t="s"')
        ? (shared[Number(value)] ?? '')
        : unescapeXml(value);
}

/** The worksheets of a downloaded workbook in tab order, each row as the texts of its cells. */
export function readXlsx(file: Buffer): { name: string; rows: string[][] }[] {
    const files = unzipFiles(file);
    const shared = [
        ...(files.get('xl/sharedStrings.xml') ?? '').matchAll(
            /<si>([\s\S]*?)<\/si>/g,
        ),
    ].map((item) => textOf(item[1]));
    const names = [
        ...(files.get('xl/workbook.xml') ?? '').matchAll(
            /<sheet [^>]*?name="([^"]*)"/g,
        ),
    ];

    return names.map((match, index) => {
        const xml = files.get(`xl/worksheets/sheet${index + 1}.xml`) ?? '';
        const rows = [...xml.matchAll(/<row[^>]*>([\s\S]*?)<\/row>/g)];

        return {
            name: unescapeXml(match[1]),
            rows: rows.map((row) =>
                [
                    ...row[1].matchAll(
                        /<c\s([^>]*?)(?:\/>|>([\s\S]*?)<\/c>)/g,
                    ),
                ].map((cell) => cellText(cell[1], cell[2] ?? '', shared)),
            ),
        };
    });
}
