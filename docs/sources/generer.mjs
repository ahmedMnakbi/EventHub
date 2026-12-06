// Génère les PDF du dossier docs/ : node docs/sources/generer.mjs
// Il faut Node et Google Chrome (variable CHROME si Chrome est installé ailleurs).
import { readFileSync, writeFileSync, mkdtempSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { join, dirname } from 'node:path';
import { tmpdir } from 'node:os';
import { fileURLToPath, pathToFileURL } from 'node:url';

const SRC = dirname(fileURLToPath(import.meta.url));
const DOCS = dirname(SRC);
const CHROME = process.env.CHROME ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const TMP = mkdtempSync(join(tmpdir(), 'eventhub-docs-'));

const esc = s => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const INK = '#1f2937', BLUE = '#1e3a8a';
const text = (x, y, s, o = '') => `<text x="${x}" y="${y}" ${o}>${esc(s)}</text>`;
const line = (pts, o = '') => `<polyline points="${pts.map(p => p.join(',')).join(' ')}" fill="none" stroke="${INK}" stroke-width="1.3" ${o}/>`;
const svg = (w, h, body) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${w} ${h}" font-family="Segoe UI, Arial, sans-serif" font-size="12" fill="${INK}">
<defs><marker id="open" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="10" markerHeight="10" orient="auto"><path d="M0 0L9 5L0 10" fill="none" stroke="${INK}" stroke-width="1.4"/></marker>
<marker id="tri" viewBox="0 0 12 12" refX="11" refY="6" markerWidth="14" markerHeight="14" orient="auto"><path d="M1 1L11 6L1 11Z" fill="#fff" stroke="${INK}"/></marker></defs>
<rect width="${w}" height="${h}" fill="#fff"/>
${body}
</svg>`;

// ---------------------------------------------------------------- classes
const W = 240, L = 15;
function cls(x, y, name, attrs, methods = [], stereo = '') {
  const head = stereo ? 38 : 26, a = attrs.length * L + 8, m = methods.length ? methods.length * L + 8 : 0;
  let s = `<rect x="${x}" y="${y}" width="${W}" height="${head + a + m}" fill="#fff" stroke="${BLUE}" stroke-width="1.4"/>
<rect x="${x}" y="${y}" width="${W}" height="${head}" fill="${stereo ? '#fef3c7' : '#dbeafe'}" stroke="${BLUE}" stroke-width="1.4"/>`;
  const mid = `text-anchor="middle"`;
  if (stereo) s += text(x + W / 2, y + 14, `«${stereo}»`, `${mid} font-size="11" font-style="italic"`);
  s += text(x + W / 2, y + head - 8, name, `${mid} font-weight="700" font-size="14"`);
  attrs.forEach((t, i) => s += text(x + 8, y + head + 15 + i * L, t));
  if (m) {
    s += line([[x, y + head + a], [x + W, y + head + a]], `stroke-opacity=".6"`);
    methods.forEach((t, i) => s += text(x + 8, y + head + a + 15 + i * L, t));
  }
  return s;
}
// Losange plein (composition) : pointe sur (x, y), vers la droite ('r') ou le bas ('d').
const dia = (x, y, d) => `<path d="${d === 'r' ? `M${x} ${y}l9 -6l9 6l-9 6Z` : `M${x} ${y}l-6 9l6 9l6 -9Z`}" fill="${INK}"/>`;
const mult = (x, y, s, o = '') => text(x, y, s, `font-size="11.5" font-weight="600" ${o}`);
const role = (x, y, s, o = 'text-anchor="middle"') => text(x, y, s, `font-size="11.5" font-style="italic" fill="${BLUE}" ${o}`);
const END = 'text-anchor="end"', dash = `stroke-dasharray="6 4" marker-end="url(#open)"`;
const A = 20, B = 365, C = 710, D = 1055;

const classes = svg(1315, 850, [
  // liens
  line([[A + W, 60], [B, 60]]), mult(A + W + 5, 55, '1..1'), mult(B - 5, 55, '0..*', END), role(312, 75, 'regroupe'),
  line([[B + W, 60], [C, 60]]), mult(B + W + 5, 55, '0..*'), mult(C - 5, 55, '1..1', END), role(657, 75, 'accueille'),
  line([[C + W, 60], [D, 60]]), dia(C + W, 60, 'r'), mult(C + W + 5, 50, '1..1'), mult(D - 5, 50, '1..*', END), role(1002, 78, 'est découpé en'),
  line([[B + 120, 257], [B + 120, 350], [C, 350]]), dia(B + 120, 257, 'd'), mult(B + 130, 275, '1..1'), mult(C - 5, 345, '0..*', END), role(600, 365, 'propose'),
  line([[D + 120, 122], [D + 120, 350], [C + W, 350]]), mult(D + 127, 138, '1..1'), mult(C + W + 5, 345, '0..*'), role(1062, 365, 'concerne'),
  line([[B, 215], [A + 120, 215], [A + 120, 290]], dash),
  line([[C + 120, 400], [C + 120, 450]]), mult(C + 127, 421, '1..1'), mult(C + 127, 445, '0..*'), role(C + 112, 433, 'est réservé dans', END),
  line([[A + W, 505], [B, 505]]), mult(A + W + 5, 500, '1..1'), mult(B - 5, 500, '0..*', END), role(312, 520, 'passe'),
  line([[B + W, 505], [C, 505]]), dia(B + W, 505, 'r'), mult(B + W + 5, 495, '1..1'), mult(C - 5, 495, '1..*', END), role(657, 523, 'contient'),
  line([[C + W, 505], [D, 505]]), dia(C + W, 505, 'r'), mult(C + W + 5, 495, '1..1'), mult(D - 5, 495, '0..*', END), role(1002, 523, 'génère'),
  line([[B + 40, 590], [B + 40, 672], [A + 120, 672], [A + 120, 690]], dash),
  line([[B + 120, 590], [B + 120, 690]]), mult(B + 127, 613, '1..1'), mult(B + 127, 685, '0..1'), role(B + 127, 655, 'reçoit', ''),
  line([[B + 215, 590], [B + 215, 636], [C + 120, 636], [C + 120, 690]]), mult(B + 222, 613, '1..1'), mult(C + 127, 685, '0..1'), role(720, 630, 'est payée par'),
  line([[C + W, 740], [D, 740]], dash),
  // classes
  cls(A, 20, 'Category', ['- id : int', '- name : string (unique)', '- slug : string (unique)', '- description : text [0..1]', '- icon : string [0..1]', '- createdAt : DateTime'], ['+ __toString() : string']),
  cls(B, 20, 'Event', ['- id : int', '- title : string', '- slug : string', '- description : text', '- images : string [1..8]', '- startAt : DateTime', '- endAt : DateTime', '- status : EventStatus', '- createdAt : DateTime'], ['+ isPast() : bool', '+ isPublished() : bool', '+ getMainImage() : string', '+ getMinPrice() : decimal']),
  cls(C, 20, 'Venue (lieu)', ['- id : int', '- name : string', '- address : string', '- city : string', '- capacity : int', '- createdAt : DateTime'], ['+ getZonesCapacity() : int']),
  cls(D, 20, 'Zone', ['- id : int', '- name : string', '- capacity : int'], ['+ isUsed() : bool']),
  cls(A, 290, 'EventStatus', ['BROUILLON', 'PUBLIÉ', 'ANNULÉ'], [], 'enumeration'),
  cls(C, 283, 'TicketType', ['- id : int', '- name : string (Standard, VIP…)', '- price : decimal(10,2)', '- quantity : int'], ['+ getRemaining() : int']),
  cls(A, 450, 'User', ['- id : int', '- email : string (unique)', '- password : string (haché)', '- roles : array', '- firstName : string', '- lastName : string', '- phone : string [0..1]', '- isActive : bool', '- createdAt : DateTime'], ['+ isAdmin() : bool', '+ getFullName() : string']),
  cls(B, 450, 'Reservation', ['- id : int', '- reference : string (unique)', '- status : ReservationStatus', '- total : decimal(10,2)', '- createdAt : DateTime'], ['+ calculateTotal() : decimal', '+ cancel() : void']),
  cls(C, 450, 'ReservationItem', ['- id : int', '- quantity : int', '- unitPrice : decimal(10,2)'], ['+ getSubtotal() : decimal']),
  cls(D, 450, 'Ticket', ['- id : int', '- serialNumber : string (unique)', '- qrCode : string', '- pdfFile : string', '/ zone : Zone (du type de billet)']),
  cls(A, 690, 'ReservationStatus', ['EN_ATTENTE', 'CONFIRMÉE', 'ANNULÉE'], [], 'enumeration'),
  cls(B, 690, 'Review (avis)', ['- id : int', '- rating : int (1 à 5)', '- comment : text', '- isApproved : bool', '- createdAt : DateTime']),
  cls(C, 690, 'Payment', ['- id : int', '- stripeSessionId : string', '- amount : decimal(10,2)', '- currency : string', '- status : PaymentStatus', '- paidAt : DateTime [0..1]', '- createdAt : DateTime']),
  cls(D, 690, 'PaymentStatus', ['EN_ATTENTE', 'PAYÉ', 'ÉCHOUÉ', 'REMBOURSÉ'], [], 'enumeration'),
  // légende
  `<rect x="${D}" y="582" width="${W}" height="94" fill="#f9fafb" stroke="#9ca3af"/>`,
  text(D + 10, 599, 'Légende', 'font-weight="700"'),
  line([[D + 10, 613], [D + 60, 613]]), dia(D + 10, 613, 'r'), text(D + 70, 617, 'composition'),
  line([[D + 10, 631], [D + 60, 631]]), text(D + 70, 635, 'association'),
  line([[D + 10, 649], [D + 60, 649]], dash), text(D + 70, 653, 'utilise (énumération)'),
  text(D + 10, 669, '/ attribut dérivé (non stocké)'),
].join('\n'));

// ---------------------------------------------------------------- cas d'utilisation
function actor(x, y, name) {
  return `<g stroke="${INK}" stroke-width="1.8" fill="none"><circle cx="${x}" cy="${y - 42}" r="13" fill="#fff"/><path d="M${x} ${y - 29}V${y + 8}M${x - 24} ${y - 16}H${x + 24}M${x} ${y + 8}L${x - 19} ${y + 36}M${x} ${y + 8}L${x + 19} ${y + 36}"/></g>`
    + text(x, y + 56, name, 'text-anchor="middle" font-weight="700" font-size="16"');
}
const RX = 185, RY = 33;
function uc(x, y, l1, l2) {
  const o = 'text-anchor="middle" font-size="15"';
  return `<ellipse cx="${x}" cy="${y}" rx="${RX}" ry="${RY}" fill="#eff6ff" stroke="${BLUE}" stroke-width="1.5"/>`
    + (l2 ? text(x, y - 3, l1, o) + text(x, y + 15, l2, o) : text(x, y + 5, l1, o));
}
const X1 = 420, X2 = 975;
// Point du bord de l'ellipse centrée en (x, y), en direction de (tx, ty).
const ep = (x, y, tx, ty) => {
  const dx = tx - x, dy = ty - y, k = 1 / Math.hypot(dx / RX, dy / RY);
  return [x + dx * k, y + dy * k];
};
function rel(from, to, kind, cond) {
  const p = ep(...from, ...to), q = ep(...to, ...from), mx = (p[0] + q[0]) / 2, my = (p[1] + q[1]) / 2;
  const ang = Math.atan2(q[1] - p[1], q[0] - p[0]) * 180 / Math.PI, r = Math.abs(ang) > 90 ? ang + 180 : ang;
  return line([p, q], dash) + `<g transform="translate(${mx} ${my}) rotate(${r})">${text(0, -7, `«${kind}»`, 'text-anchor="middle" font-size="13" font-style="italic"')}${cond ? text(0, 16, cond, 'text-anchor="middle" font-size="12"') : ''}</g>`;
}
const links = (x, y, ys) => ys.map(t => line([[x, y], [X1 - RX, t]])).join('');
const system = (h, title) => `<rect x="200" y="10" width="1000" height="${h}" fill="#fff" stroke="${INK}" stroke-width="1.6"/>` + text(700, 36, title, 'text-anchor="middle" font-weight="700" font-size="17"');
const note = (x, y, w, lines) => `<path d="M${x} ${y}H${x + w - 14}l14 14V${y + 22 + lines.length * 18}H${x}Z" fill="#fefce8" stroke="#a16207"/>` + lines.map((s, i) => text(x + 12, y + 24 + i * 18, s, 'font-size="14"')).join('');

const client = svg(1330, 850, [
  system(830, 'EventHub – Site client'),
  links(110, 165, [85, 165, 245, 325]), links(110, 560, [415, 505, 595, 720]),
  line([[80, 498], [80, 230]], 'marker-end="url(#tri)"'),
  actor(80, 165, 'Visiteur'), actor(80, 560, 'Client'),
  uc(X1, 85, 'Consulter le catalogue', 'des événements'), uc(X1, 165, "Consulter le détail", "d'un événement"), uc(X1, 245, "S'inscrire"), uc(X1, 325, "S'authentifier"),
  uc(X1, 415, 'Gérer son compte'), uc(X1, 505, 'Gérer le panier', '(un seul événement)'), uc(X1, 595, 'Réserver des billets', '(valider le panier)'), uc(X1, 720, 'Consulter ses réservations'),
  uc(X2, 85, 'Rechercher et filtrer', '(mot-clé, catégorie, ville, date, prix)'), uc(X2, 415, 'Modifier son mot de passe'),
  uc(X2, 500, 'Vérifier les places disponibles'), uc(X2, 580, 'Payer en ligne'),
  uc(X2, 655, 'Télécharger ses tickets', '(QR code, PDF)'), uc(X2, 727, 'Annuler une réservation'), uc(X2, 799, 'Donner un avis'),
  rel([X2, 85], [X1, 85], 'extend'), rel([X2, 415], [X1, 415], 'extend'),
  rel([X1, 595], [X2, 500], 'include'), rel([X1, 595], [X2, 580], 'include'),
  rel([X2, 655], [X1, 720], 'extend'), rel([X2, 727], [X1, 720], 'extend'), rel([X2, 799], [X1, 720], 'extend', '[réservation confirmée]'),
  line([[X2 + RX, 580], [1240, 580]]), actor(1265, 580, 'Stripe'),
  note(760, 190, 400, ['Le client est un visiteur inscrit.', 'Tous les cas propres au client incluent', "« S'authentifier » (rôle ROLE_USER).", 'Stripe confirme le paiement (mode test).']),
].join('\n'));

const ys = [100, 190, 280, 370, 460, 550, 640, 730];
const admin = svg(1330, 850, [
  system(830, 'EventHub – Back-office (/admin)'),
  links(110, 415, ys), actor(80, 415, 'Administrateur'),
  uc(X1, 100, 'Gérer les catégories'), uc(X1, 190, 'Gérer les lieux'), uc(X1, 280, 'Gérer les événements'), uc(X1, 370, 'Gérer les types de billets'),
  uc(X1, 460, 'Gérer les réservations'), uc(X1, 550, 'Gérer les clients'), uc(X1, 640, 'Modérer les avis'), uc(X1, 730, 'Consulter les statistiques', '(CA, billets vendus, remplissage)'),
  uc(X2, 190, "Gérer les zones d'un lieu"), uc(X2, 280, "Téléverser les images", "de l'événement"), uc(X2, 370, 'Choisir la zone du billet'),
  uc(X2, 460, 'Changer le statut', "d'une réservation"), uc(X2, 550, 'Activer / désactiver', 'un compte client'),
  rel([X2, 190], [X1, 190], 'extend'), rel([X1, 280], [X2, 280], 'include'), rel([X1, 370], [X2, 370], 'include'), rel([X2, 460], [X1, 460], 'extend'), rel([X2, 550], [X1, 550], 'extend'),
  note(740, 640, 430, ['« Gérer » les catégories, lieux, zones, événements et', 'billets = lister, ajouter, modifier, supprimer (CRUD).', "Tous les cas incluent « S'authentifier »", '(rôle ROLE_ADMIN).']),
].join('\n'));

// ---------------------------------------------------------------- PDF
const sub = 'Projet Symfony « EventHub » – Développement des applications sécurisées – Équipe : Ahmed Mnakbi, Saker Fradi, Khaled Lourimi';
const read = f => readFileSync(join(SRC, f), 'utf8');
const css = read('style.css');
const page = (title, body, land) => `<!doctype html><html lang="fr"><meta charset="utf-8"><title>${title}</title><style>${css}
@page{size:A4 ${land ? 'landscape' : 'portrait'};margin:${land ? '8mm 10mm' : '13mm 17mm'}}</style><body>${body}</body></html>`;
const sheet = (title, content) => `<section class="sheet"><h1>${title}</h1><p class="sub">${sub}</p>${content}</section>`;

writeFileSync(join(SRC, 'diagramme-classes.svg'), classes);
writeFileSync(join(SRC, 'cas-utilisation-client.svg'), client);
writeFileSync(join(SRC, 'cas-utilisation-admin.svg'), admin);

const files = {
  'diagramme-de-classes': page('EventHub – Diagramme de classes', sheet('Diagramme de classes', classes), true),
  'cas-utilisation': page("EventHub – Cas d'utilisation",
    sheet("Diagramme de cas d'utilisation – Partie client", client)
    + sheet("Diagramme de cas d'utilisation – Partie administrateur", admin)
    + sheet("Description des principaux cas d'utilisation", read('cas-utilisation-descriptions.html')), true),
  'cahier-des-charges': page('EventHub – Cahier des charges', read('cahier-des-charges.html')),
};
for (const [name, html] of Object.entries(files)) {
  const tmp = join(TMP, name + '.html');
  writeFileSync(tmp, html);
  execFileSync(CHROME, ['--headless', '--disable-gpu', '--no-pdf-header-footer', `--user-data-dir=${join(TMP, 'chrome')}`, `--print-to-pdf=${join(DOCS, name + '.pdf')}`, pathToFileURL(tmp).href], { stdio: 'ignore' });
  console.log('docs/' + name + '.pdf');
}
