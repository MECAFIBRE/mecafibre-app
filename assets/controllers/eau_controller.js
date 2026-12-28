import { Controller } from '@hotwired/stimulus';

const SOMMETS = 'attribute vec2 a;void main(){gl_Position=vec4(a,0.,1.);}';

// Déplace légèrement les pixels de l'eau. Le masque m, blanc sur le bassin, laisse le reste de la photo immobile.
const FRAGMENTS = `precision highp float;uniform vec2 r,k,o;uniform float t;uniform sampler2D p,m;
float h(vec2 q){q=fract(q*vec2(123.34,345.45));q+=dot(q,q+34.345);return fract(q.x*q.y);}
float n(vec2 q){vec2 i=floor(q),f=fract(q);f=f*f*(3.-2.*f);return mix(mix(h(i),h(i+vec2(1,0)),f.x),mix(h(i+vec2(0,1)),h(i+vec2(1,1)),f.x),f.y);}
void main(){
    vec2 u=vec2(gl_FragCoord.x/r.x,1.-gl_FragCoord.y/r.y)*k+o;
    float w=smoothstep(.35,.95,texture2D(m,u).r),z=clamp((u.y-.49)/.51,0.,1.);
    vec2 q=vec2(u.x*mix(46.,9.,z),u.y*mix(260.,48.,z));
    float a=n(q+vec2(t*.35,t*.8))+.5*n(q*2.1-vec2(t*.5,-t*1.1))-.75,b=n(q*.8+vec2(-t*.3,t*.6)+7.)-.5;
    vec2 d=vec2(a*.0085,b*.0065)*mix(.22,1.,z)*w;
    vec3 c=texture2D(p,u+d).rgb;
    c+=vec3(.5,.55,.6)*max(a,0.)*.07*w*z;
    gl_FragColor=vec4(c,1.);
}`;

/* stimulusFetch: 'lazy' */
/** Fait onduler l'eau de la photo d'ouverture. La photo seule reste affichée si WebGL manque ou si l'animation est refusée. */
export default class extends Controller {
    static targets = ['photo', 'toile'];
    static values = { masque: String };

    async connect() {
        if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        this.actif = true;
        const masque = new Image();
        masque.src = this.masqueValue;

        try {
            await Promise.all([this.photoTarget.decode(), masque.decode()]);
        } catch {
            return;
        }

        if (!this.actif || !this.preparer(masque)) {
            return;
        }

        this.visible = true;
        this.suivi = new IntersectionObserver(([entree]) => { this.visible = entree.isIntersecting; });
        this.suivi.observe(this.element);
        this.toile.hidden = false;
        this.precedent = 0;
        this.image = requestAnimationFrame((t) => this.boucle(t));
    }

    disconnect() {
        this.actif = false;
        cancelAnimationFrame(this.image);
        this.suivi?.disconnect();
        this.gl?.getExtension('WEBGL_lose_context')?.loseContext();
        this.gl = null;

        if (this.toile) {
            this.toile.hidden = true;
        }
    }

    preparer(masque) {
        // Un canvas dont le contexte a été libéré ne se réutilise pas
        this.toile = this.toileTarget.cloneNode();
        this.toileTarget.replaceWith(this.toile);
        const gl = this.gl = this.toile.getContext('webgl', { antialias: false, powerPreference: 'low-power' });

        if (!gl) {
            return false;
        }

        const programme = gl.createProgram();

        for (const [type, source] of [[gl.VERTEX_SHADER, SOMMETS], [gl.FRAGMENT_SHADER, FRAGMENTS]]) {
            const shader = gl.createShader(type);
            gl.shaderSource(shader, source);
            gl.compileShader(shader);
            gl.attachShader(programme, shader);
        }

        gl.linkProgram(programme);

        if (!gl.getProgramParameter(programme, gl.LINK_STATUS)) {
            return false;
        }

        gl.useProgram(programme);
        gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
        gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
        const sommet = gl.getAttribLocation(programme, 'a');
        gl.enableVertexAttribArray(sommet);
        gl.vertexAttribPointer(sommet, 2, gl.FLOAT, false, 0, 0);

        [this.photoTarget, masque].forEach((image, i) => {
            gl.activeTexture(gl.TEXTURE0 + i);
            gl.bindTexture(gl.TEXTURE_2D, gl.createTexture());
            gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGB, gl.RGB, gl.UNSIGNED_BYTE, image);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
            gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
        });

        this.champs = Object.fromEntries(['r', 'k', 'o', 't', 'p', 'm'].map((nom) => [nom, gl.getUniformLocation(programme, nom)]));
        gl.uniform1i(this.champs.p, 0);
        gl.uniform1i(this.champs.m, 1);
        this.qualite = Math.min(1.5, devicePixelRatio);
        this.lenteurs = 0;

        return true;
    }

    boucle(t) {
        this.image = requestAnimationFrame((suivant) => this.boucle(suivant));
        const ecart = t - this.precedent;

        if (ecart < 30 || !this.visible) {
            return;
        }

        this.precedent = t;

        // Appareil lent : on dessine moins de pixels
        if (ecart > 70 && ecart < 1000 && ++this.lenteurs > 6 && this.qualite > 0.7) {
            this.qualite *= 0.8;
            this.lenteurs = 0;
        }

        this.dessiner(t / 1000);
    }

    dessiner(secondes) {
        const { gl, toile, champs, photoTarget: photo } = this;
        const l = Math.round(toile.clientWidth * this.qualite);
        const h = Math.round(toile.clientHeight * this.qualite);

        if (!l) {
            return;
        }

        if (toile.width !== l || toile.height !== h) {
            toile.width = l;
            toile.height = h;
            gl.viewport(0, 0, l, h);
        }

        // Même cadrage que object-fit: cover et object-position: 52% 60%
        const echelle = Math.max(l / photo.naturalWidth, h / photo.naturalHeight);
        const kx = l / (photo.naturalWidth * echelle);
        const ky = h / (photo.naturalHeight * echelle);
        gl.uniform2f(champs.r, l, h);
        gl.uniform2f(champs.k, kx, ky);
        gl.uniform2f(champs.o, (1 - kx) * 0.52, (1 - ky) * 0.6);
        gl.uniform1f(champs.t, secondes);
        gl.drawArrays(gl.TRIANGLES, 0, 3);
    }
}
