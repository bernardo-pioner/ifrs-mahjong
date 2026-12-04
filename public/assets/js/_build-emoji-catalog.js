const fs = require('fs');
const path = require('path');

const temp = process.env.TEMP || process.env.TMP || '';
const whatsappPath = path.join(temp, 'emojik-pt_BR.json');
const emojiTestPath = path.join(temp, 'emoji-test.txt');
const outPath = path.join(__dirname, 'emoji-catalog.js');

const whatsapp = JSON.parse(fs.readFileSync(whatsappPath, 'utf8'));
const emojiTest = fs.readFileSync(emojiTestPath, 'utf8');

const nomes = new Map();
for (const line of emojiTest.split(/\r?\n/)) {
    if (!line || line.startsWith('#') || !line.includes('; fully-qualified')) {
        continue;
    }
    const match = line.match(/^([0-9A-F ]+)\s*;\s*fully-qualified\s*#\s*(\S+)\s+E[\d.]+\s+(.+)$/);
    if (!match) {
        continue;
    }
    nomes.set(match[1].trim().replace(/\s+/g, '-'), match[3].trim());
}

function hexParaEmoji(hex) {
    return hex
        .split('-')
        .map((parte) => String.fromCodePoint(parseInt(parte, 16)))
        .join('');
}

function nomePara(hex) {
    return nomes.get(hex) || nomes.get(hex.replace(/-FE0F/g, '')) || '';
}

const mahjongItens = [
    { c: '\u{1F004}', n: 'mahjong red dragon' },
    { c: '\u{1F000}', n: 'Vento leste' },
    { c: '\u{1F001}', n: 'Vento sul' },
    { c: '\u{1F002}', n: 'Vento oeste' },
    { c: '\u{1F003}', n: 'Vento norte' },
    { c: '\u{1F005}', n: 'Dragão verde' },
    { c: '\u{1F006}', n: 'Dragão branco' },
    { c: '\u{1F007}', n: 'Caractere 1' },
    { c: '\u{1F008}', n: 'Caractere 2' },
    { c: '\u{1F009}', n: 'Caractere 3' },
    { c: '\u{1F00A}', n: 'Caractere 4' },
    { c: '\u{1F00B}', n: 'Caractere 5' },
    { c: '\u{1F00C}', n: 'Caractere 6' },
    { c: '\u{1F00D}', n: 'Caractere 7' },
    { c: '\u{1F00E}', n: 'Caractere 8' },
    { c: '\u{1F00F}', n: 'Caractere 9' },
    { c: '\u{1F010}', n: 'Bambu 1' },
    { c: '\u{1F011}', n: 'Bambu 2' },
    { c: '\u{1F012}', n: 'Bambu 3' },
    { c: '\u{1F013}', n: 'Bambu 4' },
    { c: '\u{1F014}', n: 'Bambu 5' },
    { c: '\u{1F015}', n: 'Bambu 6' },
    { c: '\u{1F016}', n: 'Bambu 7' },
    { c: '\u{1F017}', n: 'Bambu 8' },
    { c: '\u{1F018}', n: 'Bambu 9' },
    { c: '\u{1F019}', n: 'Círculo 1' },
    { c: '\u{1F01A}', n: 'Círculo 2' },
    { c: '\u{1F01B}', n: 'Círculo 3' },
    { c: '\u{1F01C}', n: 'Círculo 4' },
    { c: '\u{1F01D}', n: 'Círculo 5' },
    { c: '\u{1F01E}', n: 'Círculo 6' },
    { c: '\u{1F01F}', n: 'Círculo 7' },
    { c: '\u{1F020}', n: 'Círculo 8' },
    { c: '\u{1F021}', n: 'Círculo 9' },
    { c: '\u{1F022}', n: 'Flor de ameixa' },
    { c: '\u{1F023}', n: 'Orquídea' },
    { c: '\u{1F024}', n: 'Bambu' },
    { c: '\u{1F025}', n: 'Crisântemo' },
    { c: '\u{1F026}', n: 'Primavera' },
    { c: '\u{1F027}', n: 'Verão' },
    { c: '\u{1F028}', n: 'Outono' },
    { c: '\u{1F029}', n: 'Inverno' },
    { c: '\u{1F02A}', n: 'Curinga' },
    { c: '\u{1F02B}', n: 'Verso da peça' },
];

const mahjong = {
    titulo: 'Mahjong',
    itens: mahjongItens,
};

const titulos = {
    'Smileys e Pessoas': 'Rostos',
    'Animais e Natureza': 'Animais e natureza',
    'Comidas e Bebidas': 'Comida e bebida',
    'Atividades': 'Atividades',
    'Viagens e Lugares': 'Viagens e lugares',
    'Objetos': 'Objetos',
    'Símbolos': 'Símbolos',
    'Bandeiras': 'Bandeiras',
};

const catalogo = [];
whatsapp.forEach((grupo, indice) => {
    catalogo.push({
        titulo: titulos[grupo.name] || grupo.name,
        itens: grupo.emojis.map((hex) => {
            const c = hexParaEmoji(hex);
            const n = nomePara(hex);
            return n ? { c, n } : { c, n: c };
        }),
    });
    if (indice === 0) {
        catalogo.push(mahjong);
    }
});

fs.writeFileSync(outPath, 'window.EMOJI_CATALOG = ' + JSON.stringify(catalogo) + ';\n', 'utf8');
console.log(catalogo.map((g) => g.titulo + ':' + g.itens.length).join('\n'));
console.log('bytes', fs.statSync(outPath).size);
