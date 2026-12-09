type Brush = CanvasRenderingContext2D;
export type ScenePoint = { x: number; y: number };
export const snowmanStartsAt = 0.65;
export const hatTipStartsAt = 4.08;
export const greetingTime = 5.8;

const clamp = (value: number) => Math.max(0, Math.min(1, value));
const progress = (time: number, start: number, end: number) => clamp((time - start) / (end - start));
const smooth = (value: number) => value * value * (3 - 2 * value);
const easeOut = (value: number) => 1 - (1 - value) ** 3;
const mix = (from: number, to: number, amount: number) => from + (to - from) * amount;

function oval(ctx: Brush, x: number, y: number, rx: number, ry: number, fill: string | CanvasGradient) {
    ctx.fillStyle = fill;
    ctx.beginPath();
    ctx.ellipse(x, y, rx, ry, 0, 0, 2 * Math.PI);
    ctx.fill();
}

function line(ctx: Brush, points: number[][], color: string, width: number) {
    ctx.strokeStyle = color;
    ctx.lineWidth = width;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.beginPath();
    points.forEach(([x, y], index) => (index === 0 ? ctx.moveTo(x, y) : ctx.lineTo(x, y)));
    ctx.stroke();
}

function glow(ctx: Brush, x: number, y: number, radius: number, color: string) {
    const gradient = ctx.createRadialGradient(x, y, 0, x, y, radius);
    gradient.addColorStop(0, color);
    gradient.addColorStop(1, 'transparent');
    oval(ctx, x, y, radius, radius, gradient);
}

function star(ctx: Brush, x: number, y: number, size: number) {
    ctx.fillStyle = '#fff0bd';
    ctx.beginPath();
    for (let i = 0; i < 10; i++) {
        const angle = -Math.PI / 2 + (i * Math.PI) / 5;
        const r = size * (i % 2 ? 0.42 : 1);
        const px = x + r * Math.cos(angle),
            py = y + r * Math.sin(angle);
        if (i === 0) ctx.moveTo(px, py);
        else ctx.lineTo(px, py);
    }
    ctx.closePath();
    ctx.fill();
}

// A fir branch with a scalloped lower edge and overlapping, snow-tipped needles.
function branch(ctx: Brush, x: number, y: number, half: number, height: number, color: string) {
    ctx.fillStyle = color;
    ctx.beginPath();
    ctx.moveTo(x, y);
    ctx.quadraticCurveTo(x - half * 0.18, y + height * 0.42, x - half, y + height * 0.86);
    ctx.quadraticCurveTo(x - half * 0.88, y + height * 0.89, x - half * 0.65, y + height * 0.84);
    ctx.quadraticCurveTo(x - half * 0.71, y + height * 0.95, x - half * 0.76, y + height);
    ctx.quadraticCurveTo(x - half * 0.31, y + height * 0.94, x - half * 0.12, y + height * 0.86);
    ctx.quadraticCurveTo(x, y + height, x + half * 0.09, y + height * 1.03);
    ctx.quadraticCurveTo(x + half * 0.19, y + height * 0.98, x + half * 0.28, y + height * 0.89);
    ctx.quadraticCurveTo(x + half * 0.59, y + height, x + half * 0.82, y + height * 0.98);
    ctx.lineTo(x + half * 0.68, y + height * 0.84);
    ctx.quadraticCurveTo(x + half * 0.9, y + height * 0.89, x + half, y + height * 0.85);
    ctx.quadraticCurveTo(x + half * 0.27, y + height * 0.42, x, y);
    ctx.fill();
}

function distantFir(ctx: Brush, x: number, ground: number, height: number, color: string) {
    for (let i = 0; i < 3; i++) {
        branch(ctx, x, ground - height * (1 - i * 0.22), height * (0.13 + i * 0.055), height * (0.43 + i * 0.06), color);
    }
}

// The landscape is painted once per viewport size, separately from the moving characters.
export function paintWinterLandscape(ctx: Brush, w: number, h: number) {
    const sky = ctx.createLinearGradient(0, 0, 0, h);
    sky.addColorStop(0, '#13203b');
    sky.addColorStop(0.43, '#455875');
    sky.addColorStop(0.71, '#9aabc0');
    sky.addColorStop(1, '#cedde6');
    ctx.fillStyle = sky;
    ctx.fillRect(0, 0, w, h);
    glow(ctx, w * 0.19, h * 0.37, Math.max(w * 0.34, h * 0.35), '#73c5ba50');
    glow(ctx, w * 0.85, h * 0.42, Math.max(w * 0.32, h * 0.33), '#aa88c64a');

    // Overlapping translucent curtains catch just a little light above the treeline.
    ctx.save();
    ctx.scale(w, h);
    for (let i = 0; i < 26; i++) {
        const offset = (i / 25) * 0.13;
        ctx.beginPath();
        ctx.moveTo(-0.08, 0.5 - offset);
        ctx.bezierCurveTo(0.14, 0.5 - offset, 0.22, 0.23 + offset * 0.35, 0.49, 0.38 - offset * 0.32);
        ctx.bezierCurveTo(0.7, 0.48 - offset, 0.71, 0.27 - offset * 0.65, 1.08, 0.32 - offset);
        ctx.strokeStyle = i < 15 ? '#8aefd908' : '#b0a5e706';
        ctx.lineWidth = 0.016;
        ctx.stroke();
    }
    ctx.restore();

    for (let i = 0; i < Math.min(112, Math.ceil(w / 9)); i++) {
        const x = ((i * 0.61803399 + 0.07) % 1) * w;
        const y = ((i * 0.38741 + 0.09) % 0.57) * h;
        oval(ctx, x, y, i % 7 === 0 ? 1.25 : 0.65, i % 7 === 0 ? 1.25 : 0.65, i % 4 ? '#e3e9f38a' : '#ffe8bfc4');
    }
    const moonX = w * 0.78,
        moonY = h * 0.17,
        moon = Math.min(17, w * 0.028);
    glow(ctx, moonX, moonY, moon * 3.2, '#f7dda129');
    ctx.fillStyle = '#f4e2b9';
    ctx.beginPath();
    ctx.arc(moonX, moonY, moon, -0.32 * Math.PI, 1.1 * Math.PI);
    ctx.quadraticCurveTo(moonX + moon * 0.14, moonY + moon * 0.5, moonX + moon * 0.54, moonY - moon * 0.845);
    ctx.fill();

    for (let layer = 0; layer < 3; layer++) {
        const ridgeY = (x: number) =>
            h * (0.58 + 0.064 * layer + Math.sin((x / w) * 6 + layer * 1.9) * 0.024 + Math.cos((x / w) * 11 - layer) * 0.011);
        const color = ['#798ba2', '#586f84', '#405c69'][layer];
        const step = 15 + layer * 9;
        for (let x = -step; x < w + step; x += step) {
            const size = (15 + layer * 10) * (1.1 + 0.44 * Math.sin(x * 0.147 + layer));
            distantFir(ctx, x, ridgeY(x) + 3, size, color);
        }
        ctx.beginPath();
        ctx.moveTo(0, h);
        for (let x = 0; x <= w + 8; x += 8) ctx.lineTo(x, ridgeY(x));
        ctx.lineTo(w, h);
        ctx.closePath();
        ctx.fillStyle = color;
        ctx.fill();
    }

    const snow = ctx.createLinearGradient(0, h * 0.7, 0, h);
    snow.addColorStop(0, '#c6d9e4');
    snow.addColorStop(0.32, '#e3edf2');
    snow.addColorStop(1, '#b6cadb');
    ctx.fillStyle = snow;
    ctx.beginPath();
    ctx.moveTo(0, h * 0.74);
    ctx.bezierCurveTo(w * 0.23, h * 0.685, w * 0.44, h * 0.805, w * 0.69, h * 0.72);
    ctx.quadraticCurveTo(w * 0.87, h * 0.666, w, h * 0.7);
    ctx.lineTo(w, h);
    ctx.lineTo(0, h);
    ctx.fill();
    ctx.fillStyle = '#f0f4f6ab';
    ctx.beginPath();
    ctx.moveTo(0, h * 0.91);
    ctx.bezierCurveTo(w * 0.32, h * 0.96, w * 0.64, h * 0.79, w, h * 0.82);
    ctx.lineTo(w, h);
    ctx.lineTo(0, h);
    ctx.fill();

    for (let i = 0; i < Math.ceil(w / 15); i++) {
        const x = ((i * 0.75488) % 1) * w,
            y = (0.78 + ((i * 0.56984) % 1) * 0.22) * h;
        oval(ctx, x, y, 0.7 + (i % 3), 0.65, '#ffffffa3');
    }
}

const treeX = 87;
const treeTop = -184;

function garlandPoint(p: number): ScenePoint {
    const angle = p * Math.PI * 5.3 - Math.PI * 0.5;
    return { x: treeX + Math.sin(angle) * (1 - p) * 62, y: mix(-22, treeTop, p) + Math.cos(angle) * (1 - p) * 5 };
}

function lightPath(time: number, origin: ScenePoint): ScenePoint {
    const base = garlandPoint(0);
    if (time >= 1.75) return garlandPoint(smooth(progress(time, 1.75, 4.6)));
    const p = smooth(progress(time, 0, 1.75)),
        q = 1 - p;
    return {
        x: q ** 3 * origin.x + 3 * q * q * p * (origin.x * 0.6) + 3 * q * p * p * -155 + p ** 3 * base.x,
        y: q ** 3 * origin.y + 3 * q * q * p * (origin.y - 124) + 3 * q * p * p * -238 + p ** 3 * base.y,
    };
}

function paintFir(ctx: Brush, time: number) {
    oval(ctx, treeX + 5, 1, 62, 7.5, '#5c798342');
    ctx.fillStyle = '#685745';
    ctx.fillRect(treeX - 6, -27, 12, 26);
    for (let i = 0; i < 5; i++) {
        const half = 74 - 11.8 * i,
            y = -93 - 22.7 * i,
            height = 85 - i * 10.2;
        branch(ctx, treeX, y, half, height, ['#24535a', '#2c6469', '#33746f', '#44807a', '#568e82'][i]);
        branch(ctx, treeX - half * 0.035, y - 1, half * 0.87, height * 0.82, ['#749b9b', '#87aaa8', '#9bbab3', '#afc9bc', '#d2dec9'][i]);
    }
    const wrapped = smooth(progress(time, 1.75, 4.6));
    ctx.beginPath();
    for (let i = 0; i <= 140 * wrapped; i++) {
        const loc = garlandPoint(i / 140);
        if (i === 0) ctx.moveTo(loc.x, loc.y);
        else ctx.lineTo(loc.x, loc.y);
    }
    ctx.strokeStyle = '#edcb80b0';
    ctx.lineWidth = 1.25;
    ctx.stroke();
    for (let i = 0; i < 28; i++) {
        const p = i / 28;
        if (p >= wrapped) break;
        const { x, y } = garlandPoint(p);
        glow(ctx, x, y, 5, '#ffcb657a');
        oval(ctx, x, y, 1.65, 1.65, i % 4 ? '#ffe4a1' : '#fff6d4');
    }
}

function snowball(ctx: Brush, x: number, y: number, rx: number, ry: number, roll: number) {
    const lit = ctx.createRadialGradient(x - rx * 0.4, y - ry * 0.52, 0, x, y, rx * 1.12);
    lit.addColorStop(0, '#fffcf0');
    lit.addColorStop(0.53, '#eff3ef');
    lit.addColorStop(0.86, '#c2d4dd');
    lit.addColorStop(1, '#91acbc');
    oval(ctx, x, y, rx, ry, lit);
    for (let i = 0; i < 7; i++) {
        const angle = i * 2.4 + roll;
        const speckX = x + Math.cos(angle) * rx * (0.38 + (i % 3) * 0.13);
        const speckY = y + Math.sin(angle) * ry * 0.65;
        oval(ctx, speckX, speckY, 0.8, 0.6, '#8099ae52');
    }
}

function paintSnowman(ctx: Brush, time: number) {
    const x = -74;
    const base = easeOut(progress(time, snowmanStartsAt, 1.88));
    const body = easeOut(progress(time, 1.62, 2.72));
    const head = easeOut(progress(time, 2.48, 3.35));
    if (base > 0) {
        const bx = x - 178 * (1 - base);
        oval(ctx, bx + 5, 1, 44, 6, '#6985964d');
        snowball(ctx, bx, -30 - Math.sin(Math.PI * base) * 4, 41, 32, base * 5);
    }
    if (body > 0) snowball(ctx, x + 2 + 108 * (1 - body), mix(-18, -74, body) - Math.sin(body * Math.PI) * 31, 30, 27, body * -4);
    if (head > 0) snowball(ctx, x + 4 - 63 * (1 - head), mix(-176, -113, head) - Math.sin(head * Math.PI) * 16, 23, 22, head * 3);
    if (time < 3.02) return;

    ctx.save();
    ctx.globalAlpha *= smooth(progress(time, 3.02, 3.48));
    ctx.translate(x, 0);
    const wave = Math.sin(progress(time, hatTipStartsAt, 5.53) * Math.PI);
    const twig = '#66534c';
    line(
        ctx,
        [
            [-23, -77],
            [-40, -86],
            [-51, -101],
        ],
        twig,
        3,
    );
    line(
        ctx,
        [
            [-41, -86],
            [-52, -87],
        ],
        twig,
        2,
    );
    const wristX = 52 - wave * 23,
        wristY = -101 - wave * 37;
    line(
        ctx,
        [
            [27, -77],
            [42, -86],
            [wristX, wristY],
        ],
        twig,
        3,
    );
    line(
        ctx,
        [
            [wristX - 2, wristY + 3],
            [wristX + 5, wristY - 3],
        ],
        twig,
        2,
    );
    line(
        ctx,
        [
            [wristX - 1, wristY + 4],
            [wristX - 6, wristY - 2],
        ],
        twig,
        2,
    );

    const flutter = Math.sin(progress(time, 3.1, greetingTime) * Math.PI * 3) * 3;
    ctx.fillStyle = '#8c639d';
    ctx.beginPath();
    ctx.moveTo(-10, -97);
    ctx.quadraticCurveTo(-17, -85, -30 + flutter, -78);
    ctx.lineTo(-23 + flutter, -71);
    ctx.quadraticCurveTo(-10, -76, -2, -93);
    ctx.fill();
    line(
        ctx,
        [
            [-23 + flutter, -78],
            [-18 + flutter, -74],
        ],
        '#d9b8d8',
        3,
    );
    ctx.strokeStyle = '#765184';
    ctx.lineWidth = 9;
    ctx.lineCap = 'round';
    ctx.beginPath();
    ctx.moveTo(-15, -97);
    ctx.quadraticCurveTo(3, -91, 23, -99);
    ctx.stroke();
    oval(ctx, -3, -115, 2.1, 2.5, '#303e48');
    oval(ctx, 12, -116, 2.1, 2.5, '#303e48');
    oval(ctx, -9, -109, 4.2, 2.3, '#d99b8c88');
    ctx.fillStyle = '#d88347';
    ctx.beginPath();
    ctx.moveTo(5, -111);
    ctx.lineTo(26, -113);
    ctx.quadraticCurveTo(14, -106, 5, -107);
    ctx.fill();
    for (let i = 0; i < 5; i++) oval(ctx, -3 + i * 3, -105 + Math.sin((i * Math.PI) / 4) * 2.4, 0.95, 0.95, '#50505b');
    for (const y of [-81, -68, -45]) oval(ctx, 5, y, 2.4, 2.6, '#59616a');

    ctx.save();
    const drop = 1 - easeOut(progress(time, 3.22, 3.94));
    ctx.translate(3 + wave * 6, -130 - drop * 46 - wave * 10);
    ctx.rotate(-0.11 + wave * 0.3 - drop * 0.2);
    ctx.fillStyle = '#333048';
    ctx.beginPath();
    ctx.moveTo(-13, 0);
    ctx.lineTo(-16, -20);
    ctx.quadraticCurveTo(0, -25, 15, -20);
    ctx.lineTo(13, 0);
    ctx.fill();
    ctx.fillStyle = '#ad81ac';
    ctx.fillRect(-13.5, -7, 27, 5);
    oval(ctx, 0, 0, 23, 3.8, '#353148');
    ctx.restore();
    ctx.restore();
}

function paintSnowmansWish(ctx: Brush, time: number) {
    const gather = smooth(progress(time, 4.42, 5.05));
    const scatter = progress(time, 5.34, greetingTime);
    if (gather === 0 || scatter === 1) return;

    // The snow caught in his hat rises into a little heart, then drifts apart.
    ctx.save();
    ctx.globalAlpha *= (1 - scatter) * Math.min(1, gather * 4);
    for (let i = 0; i < 30; i++) {
        const angle = (i / 30) * Math.PI * 2;
        const heartX = 16 * Math.sin(angle) ** 3;
        const heartY = -13 * Math.cos(angle) + 5 * Math.cos(2 * angle) + 2 * Math.cos(3 * angle) + Math.cos(4 * angle);
        const x = mix(-48, -2 + heartX, gather) + Math.sin(i * 2.4) * scatter * 18;
        const y = mix(-144, -174 + heartY, gather) - Math.sin(gather * Math.PI) * 12 - scatter * (8 + (i % 7) * 2);
        const radius = i % 4 === 0 ? 1.45 : 0.9;
        oval(ctx, x, y, radius, radius, i % 3 === 0 ? '#fff9da' : '#f4d0ae');
    }
    ctx.restore();
}

export function paintWinterStory(ctx: Brush, landscape: HTMLCanvasElement, w: number, h: number, time: number, from: ScenePoint) {
    ctx.clearRect(0, 0, w, h);
    const scale = Math.min(w / 410, h / 400, 1.65);
    const ground = h * 0.775;
    const center = h <= 640 && w / h >= 4 / 3 ? w * 0.65 : w / 2;
    ctx.save();
    ctx.globalAlpha = smooth(progress(time, 0.24, 1.55));
    ctx.drawImage(landscape, 0, 0, w, h);
    ctx.translate(center, ground);
    ctx.scale(scale, scale);
    paintFir(ctx, time);
    paintSnowman(ctx, time);
    paintSnowmansWish(ctx, time);
    ctx.restore();

    ctx.save();
    ctx.translate(center, ground);
    ctx.scale(scale, scale);
    const origin = { x: (from.x * w - center) / scale, y: (from.y * h - ground) / scale };
    if (time < 5.05) {
        // Each older point is a fainter section of the same moving star's trail.
        for (let i = 20; i > 0; i--) {
            const prev = lightPath(Math.max(0, time - i * 0.018), origin);
            const next = lightPath(Math.max(0, time - (i - 1) * 0.018), origin);
            line(
                ctx,
                [
                    [prev.x, prev.y],
                    [next.x, next.y],
                ],
                'rgba(255,219,145,' + 0.65 * (1 - i / 21) + ')',
                1 + (1 - i / 21) * 2.3,
            );
        }
    }
    const at = lightPath(time, origin);
    const bloom = Math.sin(progress(time, 4.5, 5.55) * Math.PI);
    glow(ctx, at.x, at.y, 19 + bloom * 35, '#ffd77e99');
    star(ctx, at.x, at.y, 6.8 + 4 * smooth(progress(time, 4.34, 4.78)));
    if (bloom > 0.02) {
        ctx.globalAlpha = bloom * 0.7;
        for (let i = 0; i < 8; i++) {
            const a = (i * Math.PI) / 4;
            line(
                ctx,
                [
                    [at.x + Math.cos(a) * 15, at.y + Math.sin(a) * 15],
                    [at.x + Math.cos(a) * (17 + 14 * bloom), at.y + Math.sin(a) * (17 + 14 * bloom)],
                ],
                '#ffdf9b',
                1,
            );
        }
    }
    ctx.restore();
}
