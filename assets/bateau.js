// Vedette en 3D, façon maquette d'architecte : volumes blancs, arêtes fines, partie choisie en bleu.
// Repère : x vers l'étrave, y vers le haut, z vers tribord. La coque mesure environ 2 unités.
import * as T from 'three';

export function creerBateau(canvas, calme) {
  const rendu = new T.WebGLRenderer({ canvas, antialias: true, alpha: true });
  rendu.shadowMap.enabled = true;
  rendu.shadowMap.type = T.PCFSoftShadowMap;
  rendu.toneMapping = T.ACESFilmicToneMapping;
  rendu.toneMappingExposure = 1.12;
  const scene = new T.Scene(), camera = new T.PerspectiveCamera(26, 1, .1, 40), bateau = new T.Group();
  scene.add(bateau, new T.HemisphereLight(0xffffff, 0xb9c4cc, 1.75));
  const soleil = new T.DirectionalLight(0xffffff, 2.3);
  soleil.position.set(.9, 5, 1.7);
  soleil.castShadow = true;
  soleil.shadow.mapSize.set(2048, 2048);
  Object.assign(soleil.shadow.camera, { left: -2, right: 2, top: 2, bottom: -2, near: .5, far: 9 });
  soleil.shadow.radius = 7;
  soleil.shadow.bias = -.0006;
  soleil.shadow.normalBias = .012;
  scene.add(soleil);

  // Un matériau par teinte et par partie, pour colorer chaque partie séparément
  const BLEU = new T.Color(0x14407f), TRAIT = new T.Color(0x0e1a22), TEINTES = { blanc: 0xf4f6f6, gris: 0xd3dadd, fonce: 0x59666e, verre: 0x2b3942, carene: 0xc3cdd2, metal: 0xaab4b9 };
  const mats = {}, traits = {};
  const mat = (partie, teinte) => mats[partie + teinte] ??= Object.assign(new T.MeshStandardMaterial({ color: TEINTES[teinte], roughness: teinte == 'verre' ? .18 : .62, metalness: teinte == 'metal' ? .35 : 0, side: T.DoubleSide, polygonOffset: true, polygonOffsetFactor: 1.5, polygonOffsetUnits: 1.5 }), { partie, base: new T.Color(TEINTES[teinte]) });
  const trait = (partie, force = .42) => traits[partie + force] ??= Object.assign(new T.LineBasicMaterial({ color: TRAIT, transparent: true, opacity: force }), { partie, force });
  const poser = (geo, partie, teinte, { angle = 28, dans = bateau } = {}) => {
    const m = new T.Mesh(geo, mat(partie, teinte));
    m.castShadow = m.receiveShadow = true;
    if (angle) m.add(new T.LineSegments(new T.EdgesGeometry(geo, angle), trait(partie)));
    dans.add(m);
    return m;
  };
  const V = (x, y, z) => new T.Vector3(x, y, z), fil = (pts, r, partie, teinte, dans) => poser(new T.TubeGeometry(new T.CatmullRomCurve3(pts), Math.max(8, pts.length * 3), r, 8), partie, teinte, { angle: 0, dans });
  const serie = (n, f) => Array.from({ length: n + 1 }, (_, i) => f(i / n)), mel = (a, b, t) => a + (b - a) * t;

  // Coque : quille en V, bouchain vif, étrave élancée
  const livet = u => .235 + .15 * u ** 2.6, bau = u => .335 * (u < .42 ? 1 - .07 * (1 - u / .42) ** 2 : (1 - ((u - .42) / .58) ** 2.7)), quille = u => -.2 + .4 * Math.max(0, (u - .52) / .48) ** 2.5;
  const point = (u, t, s, e = 0) => {
    const bas = t < .5, k = bas ? t / .5 : (t - .5) / .5, bouchain = mel(.36, .62, u ** 2), q = quille(u), h = livet(u) - q, b = bau(u);
    const large = bas ? .84 * k ** .92 : mel(.84, 1, k ** (1 + u * .9)), haut = bas ? bouchain * k ** 1.12 : mel(bouchain, 1, k);
    return V((u - .5) * 2 + .2 * haut * u ** 5, q + h * haut + e, s * (b * large + (t > 0 ? e : 0)));
  };
  const nappe = (nu, nt, f) => {
    const p = [], idx = [];
    for (let i = 0; i <= nu; i++) for (let j = 0; j <= nt; j++) p.push(...f(i / nu, j / nt).toArray());
    for (let i = 0; i < nu; i++) for (let j = 0; j < nt; j++) { const a = i * (nt + 1) + j, b = a + nt + 1; idx.push(a, b, a + 1, b, b + 1, a + 1); }
    const g = new T.BufferGeometry();
    g.setAttribute('position', new T.Float32BufferAttribute(p, 3));
    g.setIndex(idx);
    g.computeVertexNormals();
    return g;
  };
  for (const s of [-1, 1]) {
    poser(nappe(72, 12, (u, t) => point(u, t * .5, s)), 'carene', 'carene', { angle: 0 });
    poser(nappe(72, 12, (u, t) => point(u, .5 + t * .5, s)), 'coque', 'blanc', { angle: 0 });
    // Couples et lignes d'eau
    const ligne = (pts, partie, f) => bateau.add(new T.Line(new T.BufferGeometry().setFromPoints(pts), trait(partie, f)));
    for (let i = 0; i <= 18; i++) { ligne(serie(14, t => point(i / 18 * .985, t * .5, s, .0015)), 'carene', .2); ligne(serie(14, t => point(i / 18 * .985, .5 + t * .5, s, .0015)), 'coque', .16); }
    for (const t of [.17, .34]) ligne(serie(70, u => point(u, t, s, .0015)), 'carene', .2);
    for (const t of [.66, .83]) ligne(serie(70, u => point(u, t, s, .0015)), 'coque', .16);
    fil(serie(40, u => point(u, .5, s, .002)), .006, 'coque', 'gris');
    fil(serie(40, u => point(u, 1, s, .004)), .0125, 'coque', 'fonce');
    fil(serie(24, u => point(u * .78, .27, s, .001)), .0055, 'carene', 'gris');
    // Pavois intérieur et passavant
    const dedans = (u, y, r) => { const p = point(u, 1, s); return V(p.x, p.y + y, p.z * r); };
    poser(nappe(44, 1, (u, t) => dedans(u * .985, .004, mel(1, .86, t))), 'coque', 'blanc', { angle: 0 });
    poser(nappe(26, 1, (u, t) => dedans(.012 + u * .5, mel(.004, -.17, t), .86)), 'coque', 'gris', { angle: 0 });
    // Balcon
    const lisse = serie(18, t => dedans(.6 + t * .392, .125, .9));
    fil(lisse, .0055, 'coque', 'metal');
    for (const t of [0, .33, .66]) { const u = .6 + t * .392; fil([dedans(u, .0, .9), dedans(u, .06, .9), dedans(u, .125, .9)], .005, 'coque', 'metal'); }
  }
  const largeurPont = (u, r) => { const p = point(u, 1, 1); return [p.x, p.y, p.z * r]; };
  poser(nappe(30, 8, (u, t) => { const [x, y, z] = largeurPont(.5 + u * .487, .87); return V(x, y + .002 + .03 * (1 - (2 * t - 1) ** 2) * (1 - u * .5), z * (2 * t - 1)); }), 'coque', 'blanc', { angle: 0 });
  poser(nappe(20, 1, (u, t) => { const [x, , z] = largeurPont(.012 + u * .5, .86); return V(x, .068, z * (2 * t - 1)); }), 'coque', 'gris', { angle: 0 });
  const tableau = new T.Shape([...serie(14, t => point(0, t, 1)), ...serie(14, t => point(0, 1 - t, -1))].map(p => new T.Vector2(p.z, p.y)));
  const g = new T.ExtrudeGeometry(tableau, { depth: .03, bevelEnabled: false });
  g.rotateY(Math.PI / 2); g.translate(-1, 0, 0);
  g.scale(1, 1, -1);
  poser(g, 'coque', 'blanc');

  // Volume obtenu en poussant un profil (x, y) sur une largeur, bords adoucis
  const profil = (pts, l, r = .012) => { const e = new T.ExtrudeGeometry(new T.Shape(pts.map(p => new T.Vector2(...p))), { depth: l - 2 * r, bevelThickness: r, bevelSize: r, bevelSegments: 4, curveSegments: 10 }); e.translate(0, 0, -l / 2 + r); return e; };
  // Timonerie
  poser(profil([[-.3, .08], [-.27, .69], [.2, .69], [.4, .44], [.56, .385], [.6, .3], [.6, .25], [.25, .08]], .4, .022), 'timonerie', 'blanc', { angle: 40 });
  poser(profil([[-.47, .712], [-.45, .738], [.2, .738], [.255, .715], [.235, .705], [-.46, .7]], .47, .012), 'timonerie', 'blanc', { angle: 40 });
  for (const s of [-1, 1]) {
    const vitre = pts => { const f = new T.ShapeGeometry(new T.Shape(pts.map(p => new T.Vector2(...p)))); f.translate(0, 0, s * .2025); poser(f, 'timonerie', 'verre', { angle: 1 }); };
    vitre([[-.235, .47], [-.222, .65], [-.02, .65], [-.02, .47]]);
    vitre([[.012, .47], [.012, .65], [.185, .65], [.315, .47]]);
    vitre([[.4, .335], [.4, .375], [.5, .35], [.5, .325]]);
    fil([V(-.43, .24, s * .205), V(-.44, .5, s * .21), V(-.44, .7, s * .215)], .008, 'timonerie', 'metal');
  }
  for (const [a, b] of [[-.176, -.006], [.006, .176]]) {
    const pb = [];
    for (const [x, y] of [[.222, .69], [.395, .474]]) for (const z of [a, b]) pb.push(x + .012, y + .01, z);
    const f = new T.BufferGeometry(); f.setAttribute('position', new T.Float32BufferAttribute(pb, 3)); f.setIndex([0, 2, 1, 1, 2, 3]); f.computeVertexNormals();
    poser(f, 'timonerie', 'verre', { angle: 1 });
  }
  // Électronique : arceau, radar, antennes, feu, écran de cockpit
  const cyl = (r1, r2, h, x, y, z, partie, teinte, dans, n = 28) => { const c = new T.CylinderGeometry(r1, r2, h, n); c.translate(x, y, z); return poser(c, partie, teinte, { dans, angle: 35 }); };
  fil([V(-.3, .72, -.17), V(-.32, .86, -.15), V(-.32, .885, 0), V(-.32, .86, .15), V(-.3, .72, .17)], .011, 'elec', 'metal');
  cyl(.082, .088, .042, -.315, .915, 0, 'elec', 'blanc', bateau, 40); cyl(.07, .082, .012, -.315, .942, 0, 'elec', 'blanc', bateau, 40);
  cyl(.0028, .005, .62, -.32, 1.17, .13, 'elec', 'fonce', bateau, 10); cyl(.0028, .005, .36, -.32, 1.04, -.13, 'elec', 'fonce', bateau, 10);
  cyl(.004, .006, .1, -.1, .79, 0, 'elec', 'metal', bateau, 10); cyl(.03, .034, .02, -.1, .845, 0, 'elec', 'blanc');
  cyl(.004, .006, .06, .08, .77, .1, 'elec', 'metal', bateau, 10); cyl(.022, .022, .018, .08, .805, .1, 'elec', 'fonce');
  poser(profil([[-.35, .4], [-.36, .54], [-.345, .545], [-.335, .4]], .15, .004), 'elec', 'verre');
  // Antenne satellite plate sur le toit de la timonerie, à bâbord des feux
  const ANT = { x: -.19, z: .115 };
  cyl(.038, .042, .016, ANT.x, .746, ANT.z, 'elec', 'blanc', bateau, 24);
  cyl(.013, .013, .04, ANT.x, .772, ANT.z, 'elec', 'metal', bateau, 12);
  const plaque = new T.BoxGeometry(.14, .012, .11);
  plaque.rotateZ(.28);
  plaque.translate(ANT.x, .80, ANT.z);
  poser(plaque, 'elec', 'fonce', { angle: 40 });
  // Ondes du signal. Le groupe pivote vers la caméra dans cadrer(), sinon l'éventail s'aplatit en tournant.
  const signal = new T.Group();
  signal.position.set(ANT.x, .888, ANT.z);
  bateau.add(signal);
  poser(new T.SphereGeometry(.0095, 12, 8), 'elec', 'metal', { dans: signal, angle: 0 });
  for (const r of [.032, .055, .078]) {
    const onde = new T.TorusGeometry(r, .0055, 8, 24, 1.2);
    onde.rotateZ(Math.PI / 2 - .6);
    poser(onde, 'elec', 'metal', { dans: signal, angle: 0 });
  }
  // Coffres du cockpit
  poser(profil([[-.93, .07], [-.93, .2], [-.8, .2], [-.8, .07]], .5, .014), 'coque', 'blanc', { angle: 40 });

  // Moteur hors-bord. Le pivot porte l'axe de direction, au tableau arrière : le vérin hydraulique
  // fait tourner le moteur autour de lui. Le groupe intérieur annule le décalage, pour que les
  // pièces gardent les coordonnées absolues du reste de la maquette.
  const AXE = -1.08;
  const direction = new T.Group(); direction.position.set(AXE, 0, 0); bateau.add(direction);
  const moteur = new T.Group(); moteur.position.set(-AXE, 0, 0); direction.add(moteur);
  poser(profil([[-1.33, .3], [-1.345, .42], [-1.32, .5], [-1.24, .535], [-1.11, .515], [-1.075, .45], [-1.08, .3]], .165, .03), 'moteur', 'fonce', { dans: moteur, angle: 50 });
  poser(profil([[-1.315, .262], [-1.33, .3], [-1.075, .3], [-1.09, .262]], .172, .01), 'moteur', 'metal', { dans: moteur, angle: 50 });
  poser(profil([[-1.27, .27], [-1.1, .27], [-1.115, -.02], [-1.135, -.2], [-1.235, -.2], [-1.225, -.02]], .066, .016), 'moteur', 'gris', { dans: moteur, angle: 50 });
  poser(profil([[-1.36, -.205], [-1.36, -.217], [-1.1, -.217], [-1.085, -.205]], .15, .003), 'moteur', 'gris', { dans: moteur });
  poser(profil([[-1.24, -.21], [-1.13, -.21], [-1.125, -.33], [-1.23, -.33]], .034, .01), 'moteur', 'gris', { dans: moteur, angle: 50 });
  const torpille = new T.CapsuleGeometry(.034, .15, 8, 24); torpille.rotateZ(Math.PI / 2); torpille.translate(-1.185, -.32, 0);
  poser(torpille, 'moteur', 'gris', { dans: moteur, angle: 0 });
  poser(profil([[-1.24, -.34], [-1.15, -.34], [-1.2, -.445], [-1.24, -.44]], .012, .003), 'moteur', 'gris', { dans: moteur });
  const helice = new T.Group(); helice.position.set(-1.325, -.32, 0); moteur.add(helice);
  const moyeu = new T.CylinderGeometry(.021, .03, .07, 24); moyeu.rotateZ(Math.PI / 2);
  poser(moyeu, 'moteur', 'metal', { dans: helice, angle: 50 });
  for (let i = 0; i < 3; i++) {
    const pale = nappe(12, 10, (r, t) => { const R = .022 + r * .088, a = (t - .5) * 1.75 * Math.sin(Math.PI * (.2 + r * .76)) ** .7 + r * .45, v = (t - .5) * .075 * (1 - r * .35); return V(v, R * Math.cos(a), R * Math.sin(a)); });
    pale.rotateX(i * Math.PI * 2 / 3);
    poser(pale, 'moteur', 'metal', { dans: helice, angle: 0 }).add(new T.LineSegments(new T.EdgesGeometry(pale, 60), trait('moteur')));
  }
  // Hydraulique : chaise, vérins de relevage, vérin de direction, flexibles
  for (const s of [-1, 1]) {
    poser(profil([[-1.1, .27], [-1.0, .27], [-1.0, .03], [-1.06, .03]], .016, .004).translate(0, 0, s * .058), 'hydro', 'metal', { angle: 40 });
    const verin = (a, b, r, teinte) => { const d = b.clone().sub(a), c = new T.CylinderGeometry(r, r, d.length(), 20), m = poser(c, 'hydro', teinte, { angle: 40 }); m.position.copy(a).addScaledVector(d, .5); m.quaternion.setFromUnitVectors(V(0, 1, 0), d.normalize()); };
    verin(V(-1.015, -.015, s * .036), V(-1.055, .1, s * .036), .015, 'fonce'); verin(V(-1.055, .1, s * .036), V(-1.09, .2, s * .036), .0075, 'metal');
    fil([V(-1.04, .29, s * .05), V(-1.0, .36, s * .09), V(-.93, .33, s * .12), V(-.9, .21, s * .13)], .0075, 'hydro', 'fonce');
  }
  const dir = new T.CylinderGeometry(.013, .013, .2, 20); dir.rotateX(Math.PI / 2); dir.translate(-1.055, .285, 0); poser(dir, 'hydro', 'fonce', { angle: 40 });
  const tige = new T.CylinderGeometry(.006, .006, .3, 16); tige.rotateX(Math.PI / 2); tige.translate(-1.055, .285, 0);
  const tigeVerin = poser(tige, 'hydro', 'metal', { angle: 0 });

  // Équipement de pont : porte-cannes sur les plats-bords, guindeau et ancre à l'étrave
  const bord = (u, s, y = 0, r = 1) => { const p = point(u, 1, s); return V(p.x, p.y + y, p.z * r); };
  for (const s of [-1, 1]) {
    for (const u of [.2, .32, .44]) {
      fil([bord(u, s, -.006, .99), bord(u, s, .016, 1.0)], .023, 'equipement', 'fonce');
      fil([bord(u, s, .004, .99), bord(u, s, .125, 1.1)], .015, 'equipement', 'metal');
    }
  }
  // Moteur électrique d'étrave, type Minn Kota : platine sur le pont, bras déployé devant l'étrave
  const PROUE = bord(.93, 1).y + .012, AXEP = 1.245, BAS = PROUE - .46;
  // Platine en porte-à-faux au-dessus de l'étrave, comme sur un bateau de pêche
  poser(profil([[.96, PROUE - .004], [1.27, PROUE + .028], [1.27, PROUE + .058], [.96, PROUE + .03]], .1, .01), 'equipement', 'blanc', { angle: 40 });
  // Tête de commande, inclinée vers le cockpit
  poser(profil([[1.0, PROUE + .04], [1.14, PROUE + .055], [1.135, PROUE + .115], [.995, PROUE + .095]], .075, .012), 'equipement', 'blanc', { angle: 40 });
  // Bras : il descend devant l'étrave, sans toucher la coque
  cyl(.0115, .0115, .52, AXEP, BAS + .26, 0, 'equipement', 'metal', bateau, 14);
  const embase = new T.CapsuleGeometry(.026, .08, 8, 20); embase.rotateZ(Math.PI / 2); embase.translate(AXEP, BAS, 0);
  poser(embase, 'equipement', 'fonce', { angle: 0 });
  const ogive = new T.ConeGeometry(.022, .035, 16); ogive.rotateZ(Math.PI / 2); ogive.translate(AXEP - .085, BAS, 0);
  poser(ogive, 'equipement', 'fonce', { angle: 30 });
  for (let i = 0; i < 3; i++) {
    const pale = nappe(8, 8, (r, t) => { const R = .017 + r * .05, a = (t - .5) * 1.5 + r * .4; return V((t - .5) * .045 * (1 - r * .3), R * Math.cos(a), R * Math.sin(a)); });
    pale.rotateX(i * Math.PI * 2 / 3); pale.translate(AXEP - .072, BAS, 0);
    poser(pale, 'equipement', 'metal', { angle: 0 });
  }
  // Câble spiralé entre la tête et la platine
  fil(serie(30, t => V(1.03 + .03 * Math.cos(t * 10), PROUE + .092 - t * .055, .042 + .03 * Math.sin(t * 10))), .0055, 'equipement', 'fonce');

  // Ber : le bateau est au sec, comme à l'atelier
  const SOL = -.6;
  for (const x of [-.62, .3]) {
    poser(new T.BoxGeometry(.13, .1, .2).translate(x, SOL + .05, 0), 'ber', 'gris'); poser(new T.BoxGeometry(.1, quille((x + 1) / 2) - SOL - .1, .13).translate(x, (SOL + .1 + quille((x + 1) / 2)) / 2, 0), 'ber', 'gris');
    for (const s of [-1, 1]) {
      const p = point((x + 1.02) / 2, .4, s), pied = V(p.x, SOL, p.z * 1.5);
      fil([pied, pied.clone().lerp(p, .5), p], .013, 'ber', 'metal');
      const tampon = new T.CylinderGeometry(.045, .045, .014, 24); tampon.rotateX(-s * 1.05); tampon.translate(p.x, p.y - .012, p.z + s * .006); poser(tampon, 'ber', 'fonce');
      for (const d of [-.13, .13]) fil([V(p.x, SOL + .2, mel(pied.z, p.z, .5)), V(p.x + d * .6, SOL + .1, pied.z * 1.06), V(p.x + d, SOL + .008, pied.z * 1.12)], .008, 'ber', 'metal');
    }
  }
  const sol = new T.Mesh(new T.PlaneGeometry(14, 14), new T.ShadowMaterial({ opacity: .15 }));
  sol.rotation.x = -Math.PI / 2; sol.position.y = SOL; sol.receiveShadow = true; scene.add(sol);

  // Points de vue : cible, azimut, hauteur, distance. Azimut 0 = profil tribord, positif vers l'étrave
  const VUES = {
    moteur: [[-.98, .06, 0], -.95, .16, 3.3, ['moteur']], elec: [[-.12, .66, 0], -.62, .36, 3.7, ['elec']],
    coque: [[.05, .1, 0], .62, .16, 5.1, ['coque', 'timonerie']], lo: [[.02, -.08, 0], .5, -.055, 4.9, ['carene', 'ber']],
    hydro: [[-1.05, .13, 0], -.2, .2, 2.5, ['hydro']], equipement: [[.34, .08, 0], .86, .26, 5.9, ['equipement']],
    tout: [[-.05, .17, 0], .72, .24, 5.7, ['moteur', 'elec', 'coque', 'timonerie', 'carene', 'hydro', 'equipement']],
  };
  let image = 0, vue = 'moteur', tour = 0, prise = null, visible = true, dernier = 0;
  const etat = { x: -.02, y: .14, z: 0, a: .3, h: .26, d: 6.6, allume: {} };
  function cadrer(k) {
    const [c, a, h, d] = VUES[vue], but = { x: c[0], y: c[1], z: c[2], a: a + tour, h, d: d * Math.max(1, 1.18 / camera.aspect) };
    for (const n in but) etat[n] += (but[n] - etat[n]) * k;
    for (const m of [...Object.values(mats), ...Object.values(traits)]) {
      const p = m.partie, v = etat.allume[p] = (etat.allume[p] ?? 0) + ((VUES[vue][4].includes(p) ? (vue == 'tout' ? .0 : 1) : 0) - (etat.allume[p] ?? 0)) * k * .5;
      if (m.base) m.color.copy(m.base).lerp(BLEU, v * (m.base.r > .5 ? .74 : .5)); else { m.color.copy(TRAIT).lerp(BLEU, v); m.opacity = m.force + v * .3; }
    }
    camera.position.set(etat.x + Math.sin(etat.a) * Math.cos(etat.h) * etat.d, etat.y + Math.sin(etat.h) * etat.d, etat.z + Math.cos(etat.a) * Math.cos(etat.h) * etat.d);
    camera.lookAt(etat.x, etat.y, etat.z);
    signal.rotation.y = Math.atan2(camera.position.x - signal.position.x, camera.position.z - signal.position.z);
  }
  function dessiner() { rendu.render(scene, camera); }
  function taille() {
    const l = canvas.clientWidth, h = canvas.clientHeight;
    if (!l) return;
    rendu.setPixelRatio(Math.min(2, devicePixelRatio)); rendu.setSize(l, h, false);
    camera.aspect = l / h; camera.updateProjectionMatrix(); cadrer(calme ? 1 : 0); dessiner();
  }
  const suiviTaille = new ResizeObserver(taille); suiviTaille.observe(canvas);
  const suiviVue = new IntersectionObserver(l => visible = l[0].isIntersecting); suiviVue.observe(canvas);
  canvas.onpointerdown = e => { prise = e.clientX; canvas.setPointerCapture(e.pointerId); };
  canvas.onpointermove = e => { if (prise == null) return; tour -= (e.clientX - prise) * .008; prise = e.clientX; if (calme) { cadrer(1); dessiner(); } };
  canvas.onpointerup = canvas.onpointercancel = () => prise = null;
  function boucle(t) {
    image = requestAnimationFrame(boucle);
    if (!visible || t - dernier < 15) return;
    const dt = Math.min(.05, (t - dernier) / 1000); dernier = t;
    if (prise == null) tour += Math.cos(t / 5200) * dt * .055;
    helice.rotation.x += dt * (etat.allume.moteur ?? 0) * 5;
    // Le moteur balaie bâbord tribord quand l'hydraulique est en avant, et la tige du vérin suit
    direction.rotation.y = Math.sin(t / 1500) * .3 * (etat.allume.hydro ?? 0);
    tigeVerin.position.z = Math.sin(direction.rotation.y) * .085;
    cadrer(1 - Math.exp(-dt * 3.4)); dessiner();
  }
  taille();
  if (!calme) image = requestAnimationFrame(boucle);
  return {
    montrer(v) { vue = v; tour = 0; if (calme) { for (let i = 0; i < 40; i++) cadrer(1); dessiner(); } },
    // Turbo change de page sans recharger : sans ce nettoyage, l'animation et la mémoire vidéo resteraient
    arreter() {
      cancelAnimationFrame(image); suiviTaille.disconnect(); suiviVue.disconnect();
      scene.traverse(o => { o.geometry?.dispose(); o.material?.dispose(); });
      rendu.dispose(); rendu.forceContextLoss();
    },
  };
}
