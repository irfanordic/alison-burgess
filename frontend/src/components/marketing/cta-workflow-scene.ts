type Point = readonly [x: number, y: number];
type Curve = readonly [Point, Point, Point, Point];

type Stroke = {
  curve: Curve;
  start: number;
  end: number;
  width: number;
};

type Branch = readonly [stem: number, attachment: number, tip: Point, bend: number];
type Drawing = {
  trunk: readonly Point[];
  branches: readonly Branch[];
  symbol: string;
  accent: string;
  delay: number;
  duration: number;
};

export const sceneWidth = 900;
export const sceneHeight = 280;

const baseline = 263;
const drawingWidth = sceneWidth / 3;
const drawings: Drawing[] = [
  {
    trunk: [[146, baseline], [144, 209], [151, 158], [144, 110], [151, 59]],
    branches: [
      [0, 0.72, [81, 150], -0.22],
      [1, 0.5, [223, 128], 0.25],
      [2, 0.42, [89, 86], -0.18],
      [2, 0.83, [207, 85], 0.11],
      [3, 0.18, [104, 91], -0.15],
    ],
    symbol: "M-22 -8H-8L-3 -3H22V16H-22Z M-22 -8V-15H-8L-3 -10H16V-3 M-15 9H4",
    accent: "#af7030",
    delay: 0,
    duration: 4700,
  },
  {
    trunk: [[147, baseline], [152, 204], [146, 148], [150, 100], [143, 53]],
    branches: [
      [0, 0.75, [67, 139], -0.23],
      [1, 0.24, [236, 126], 0.24],
      [1, 0.82, [82, 111], -0.19],
      [2, 0.46, [208, 75], 0.19],
      [3, 0.16, [99, 81], -0.16],
    ],
    symbol: "M-18 -14H18V16H-18Z M-18 -5H18 M-10 -18V-10 M10 -18V-10 M-10 5L-4 10L7 1",
    accent: "#af6673",
    delay: 350,
    duration: 5100,
  },
  {
    trunk: [[146, baseline], [142, 210], [151, 160], [164, 113], [177, 78]],
    branches: [
      [0, 0.83, [71, 153], -0.24],
      [1, 0.36, [237, 135], 0.21],
      [1, 0.94, [94, 112], -0.16],
      [2, 0.50, [221, 93], 0.17],
      [3, 0.28, [119, 84], -0.12],
    ],
    symbol: "M-15 -20H5L15 -10V19H-15Z M5 -20V-10H15 M-8 -4H7 M-8 3H7 M0 11H7",
    accent: "#52796c",
    delay: 650,
    duration: 5400,
  },
];

export const sceneDuration = Math.max(...drawings.map(({ delay, duration }) => delay + duration));

function mix([ax, ay]: Point, [bx, by]: Point, fraction: number): Point {
  return [ax + (bx - ax) * fraction, ay + (by - ay) * fraction];
}

// The left half of a split cubic follows the original branch from its root up to this point.
function splitAt([a, b, c, d]: Curve, fraction: number): Curve {
  const ab = mix(a, b, fraction);
  const bc = mix(b, c, fraction);
  const cd = mix(c, d, fraction);
  const abc = mix(ab, bc, fraction);
  const bcd = mix(bc, cd, fraction);
  return [a, ab, abc, mix(abc, bcd, fraction)];
}

function bentLine(from: Point, to: Point, bend: number): Curve {
  const dx = to[0] - from[0];
  const dy = to[1] - from[1];
  return [
    from,
    [from[0] + dx * 0.26 + dy * bend, from[1] + dy * 0.26 - dx * bend],
    [from[0] + dx * 0.74 + dy * bend * 0.48, from[1] + dy * 0.74 - dx * bend * 0.48],
    to,
  ];
}

function join(parent: Stroke, attachment: number, tip: Point, bend: number, interval: number, width: number): Stroke {
  const start = parent.start + (parent.end - parent.start) * attachment;
  const from = splitAt(parent.curve, attachment)[3];
  return { curve: bentLine(from, tip, bend), start, end: start + interval, width };
}

function buildDrawing({ trunk, branches }: Drawing) {
  const stem = trunk.slice(1).map((tip, index) => ({
    curve: bentLine(trunk[index], tip, index % 2 === 0 ? -0.10 : 0.10),
    start: index * 0.16,
    end: (index + 1) * 0.16,
    width: [4.7, 3.3, 2.1, 1.2][index],
  }));
  const limbs = branches.map(([parent, attachment, tip, bend], index) =>
    join(stem[parent], attachment, tip, bend, 0.29 - index * 0.018, 1.55 - index * 0.14),
  );
  const twigs = limbs.flatMap((limb, index) =>
    [0.42, 0.62, 0.80].map((attachment, twigIndex) => {
      const from = splitAt(limb.curve, attachment)[3];
      const side = (index + twigIndex) % 2 === 0 ? -1 : 1;
      const tip: Point = [from[0] + side * (13 + twigIndex * 4), from[1] - 26 - (index % 3) * 4];
      return join(limb, attachment, tip, side * 0.22, 0.19, 0.7);
    }),
  );
  return { strokes: [...stem, ...limbs, ...twigs], buds: [...limbs, ...twigs] };
}

function progress(time: number, start: number, end: number) {
  return Math.max(0, Math.min(1, (time - start) / (end - start)));
}

export function createWorkflowPainter(context: CanvasRenderingContext2D) {
  const forms = drawings.map(drawing => {
    const [tipX, tipY] = drawing.trunk[drawing.trunk.length - 1];
    return {
      ...drawing,
      ...buildDrawing(drawing),
      glyph: new Path2D(drawing.symbol),
      glyphOrigin: [tipX, tipY - 18] as Point,
    };
  });

  return (elapsed: number) => {
    context.clearRect(0, 0, sceneWidth, sceneHeight);
    context.lineCap = "round";
    context.lineJoin = "round";

    for (const [index, form] of forms.entries()) {
      const time = progress(elapsed, form.delay, form.delay + form.duration);
      context.save();
      context.translate(index * drawingWidth, 0);

      context.strokeStyle = "#b7ab96";
      context.lineWidth = 0.8;
      context.beginPath();
      context.moveTo(63, baseline + 0.5);
      context.lineTo(237, baseline + 0.5);
      context.stroke();

      context.strokeStyle = "#29384a";
      for (const stroke of form.strokes) {
        const grown = progress(time, stroke.start, stroke.end);
        if (grown === 0) continue;
        const [a, b, c, d] = grown < 1 ? splitAt(stroke.curve, grown) : stroke.curve;
        context.lineWidth = stroke.width;
        context.beginPath();
        context.moveTo(...a);
        context.bezierCurveTo(...b, ...c, ...d);
        context.stroke();
      }

      context.fillStyle = form.accent;
      for (const [budIndex, bud] of form.buds.entries()) {
        const opened = progress(time, bud.end - 0.01, bud.end + 0.09);
        if (opened === 0) continue;
        const [x, y] = bud.curve[3];
        const spread = 1.1 + (budIndex % 3) * 0.35;
        context.globalAlpha = opened * 0.82;
        context.beginPath();
        context.ellipse(x, y - 1, 1.15 * opened, (spread + 1.5) * opened, budIndex % 2 === 0 ? 0.5 : -0.5, 0, Math.PI * 2);
        context.ellipse(x + spread, y + 1, 1.25 * opened, 0.85 * opened, -0.4, 0, Math.PI * 2);
        context.fill();
      }

      const symbolVisible = progress(time, 0.65, 0.91);
      context.globalAlpha = symbolVisible;
      context.translate(...form.glyphOrigin);
      context.strokeStyle = form.accent;
      context.lineWidth = 1.85;
      context.stroke(form.glyph);
      context.restore();
    }
  };
}
