/*
 * Moving background of the login pages: volunteers in action, drawn while the page is open.
 *
 * Two canvases lie behind the page. WebGL draws the sky, the water and the light of a scene (skyShader),
 * a 2D canvas draws the people as silhouettes (figures). No pictures, no libraries.
 *
 * - Without WebGL the photo from login.css is shown (class login-photo), without JavaScript as well.
 * - Who prefers reduced motion gets one still picture.
 * - The browser stops it by itself while the tab is in the background.
 */
(function () {
    'use strict';

    /*
     * One program per scene (SC), this keeps each of them small. R: size, T: time, Z.z: opacity, Z.w: place of the light
     */
    const skyShader = `precision highp float;uniform vec2 R;uniform float T;uniform vec4 Z;
float h(vec2 p){p=fract(p*vec2(123.34,456.21));p+=dot(p,p+45.32);return fract(p.x*p.y);}
float n(vec2 p){vec2 i=floor(p),f=fract(p);f=f*f*f*(f*(f*6.-15.)+10.);return mix(mix(h(i),h(i+vec2(1,0)),f.x),mix(h(i+vec2(0,1)),h(i+vec2(1,1)),f.x),f.y);}
float fbm(vec2 p){float a=.5,s=0.;for(int i=0;i<5;i++){s+=a*n(p);p=mat2(1.6,1.2,-1.2,1.6)*p+7.3;a*=.5;}return s;}
float stars(vec2 p,float d){vec2 i=floor(p*d),f=fract(p*d)-.5;float r=h(i);vec2 o=(vec2(h(i+3.1),h(i+8.7))-.5)*.7;return step(.86,r)*smoothstep(.09,.0,length(f-o))*(.55+.45*sin(T*(.6+r*2.)+r*90.))*fract(r*37.);}
#if SC==2
float ridge(float x,float s,float o){return fbm(vec2(x*s+o,o*1.7))*.75+.25*(1.-abs(2.*n(vec2(x*s*1.9+o,3.))-1.));}
vec3 sea(vec2 s){
 float a=R.x/R.y;vec2 p=vec2((s.x-.5)*a,1.-s.y);vec2 S=vec2(a>1.?.42:.12,.60);
 float y=p.y;vec3 c=mix(vec3(.99,.72,.47),vec3(.50,.50,.68),smoothstep(.52,.74,y));c=mix(c,vec3(.07,.13,.30),smoothstep(.66,1.08,y));
 float ds=length((p-S)*vec2(1.,1.25));c+=vec3(1.,.62,.30)*exp(-ds*4.2)*.75+vec3(1.,.9,.7)*exp(-ds*26.)*.9;
 float ci=fbm(vec2(p.x*1.6-T*.012,y*9.));c=mix(c,vec3(1.,.66,.52),smoothstep(.5,.8,ci)*.45*smoothstep(.60,.72,y)*(1.-smoothstep(.85,1.,y)));
 c+=stars(p,42.)*smoothstep(.82,1.,y)*.6;
 for(int i=0;i<5;i++){float f=float(i),sp=.0035*(1.+f*f*.8),x=p.x+T*sp;
  float b=.545-f*.105,hh=b+(.10+.045*f)*(ridge(x,1.9-f*.16,f*13.7+2.)-.42)*1.9;
  vec3 m=mix(vec3(.60,.46,.52),vec3(.035,.06,.13),f/4.);m+=vec3(.5,.25,.1)*exp(-ds*3.)*(1.-f/5.)*.6;
  float e=smoothstep(.0,.0025+.001*f,hh-y);c=mix(c,m,e);
  float fx=p.x*(1.5-f*.12)+T*(.014+.008*f)+f*9.;float t=fbm(vec2(fx,y*(5.-f*.4)-T*.006)+.5*fbm(vec2(fx*1.7,y*6.+T*.012)));
  float top=b-.035+.085*(t-.35);float fo=smoothstep(top+.045,top-.055,y)*(.62+.38*t);
  vec3 fc=mix(vec3(1.,.80,.66),vec3(.30,.38,.56),f/4.5);fc*=.72+.55*t;fc+=vec3(.5,.25,.08)*exp(-ds*2.6)*(1.-f/5.);
  c=mix(c,fc,clamp(fo,0.,1.)*(f<3.5?.93:.45));}
 c=mix(vec3(dot(c,vec3(.3,.59,.11))),c,1.18)*vec3(1.08,1.,1.02);return c*mix(1.,.55,smoothstep(.32,.0,y));}
#endif
vec3 vol(vec2 s){float a=R.x/R.y;vec2 p=vec2((s.x-.5)*a,s.y);vec3 c;

#if SC==0
{float hz=.66;c=mix(vec3(.05,.12,.27),vec3(.98,.56,.32),pow(smoothstep(.0,hz,p.y),2.2));vec2 S=vec2(a>1.?-.30*a:.0,hz-.01);float ds=length((p-S)*vec2(1.,1.4));c+=vec3(1.,.55,.25)*exp(-ds*5.)*.6+vec3(1.,.85,.6)*exp(-ds*32.)*.8;
  float cl=smoothstep(.44,.74,fbm(vec2(p.x*1.6-T*.012,p.y*8.)));c=mix(c,mix(vec3(.16,.17,.32),vec3(1.,.52,.38),smoothstep(.2,.62,p.y)),cl*.6*(1.-smoothstep(.56,.64,p.y)));
  if(p.y>hz){float d=(p.y-hz)/(1.-hz),z=1./(d+.05);float r=n(vec2(p.x*9.*z*.35+T*.2,z*9.+T*1.3))*.6+n(vec2(p.x*30.*z*.3-T*.3,z*22.+T*2.1))*.4;c=mix(vec3(.72,.40,.29),vec3(.05,.12,.25),smoothstep(0.,.38,d));c*=.62+.8*r;c+=vec3(1.,.66,.36)*smoothstep(.52,.86,r)*exp(-abs(p.x-S.x)*(5.-3.*d))*.95;}
}
#elif SC==1
{float fx=(Z.w-.5)*a;float sm=fbm(vec2(p.x*1.7-T*.05,p.y*2.1+T*.13)+.8*fbm(vec2(p.x*2.-T*.03,p.y*2.5+T*.2)));float gl=exp(-length((p-vec2(fx,.50))*vec2(1.,1.1))*2.3);
  c=mix(vec3(.018,.016,.030),vec3(.10,.055,.05),smoothstep(.3,.8,sm));c+=vec3(1.,.34,.07)*gl*(.35+1.0*sm)*(.92+.08*sin(T*7.)*sin(T*3.1));
  vec2 q=vec2((p.x-fx)*3.,p.y);float fn=fbm(vec2(q.x*2.2,q.y*5.+T*1.5)+.6*fbm(vec2(q.x*4.,q.y*8.+T*2.2)));float ht=(.62-p.y)/.46;float fl=smoothstep(.0,.35,fn*1.25-.16-ht*.62-pow(abs(q.x-.35)*.62,3.))*step(-.6,ht);c=mix(c,mix(vec3(.95,.22,.03),vec3(1.,.80,.34),smoothstep(.2,.95,fn*1.5-ht*.7)),fl*.92);
  for(int i=0;i<2;i++){float g=14.+float(i)*9.;vec2 e=vec2(p.x+.10*sin(p.y*7.+T*.8)+T*.03,p.y+T*(.10+.05*float(i)))*g;vec2 ei=floor(e);float r=h(ei);vec2 o=(vec2(h(ei+2.),h(ei+5.))-.5)*.7;c+=vec3(1.,.50,.14)*step(.84,r)*smoothstep(.075,.0,length(fract(e)-.5-o))*(.4+.6*sin(T*5.+r*80.))*smoothstep(1.3,.1,abs(p.x-fx))*1.4;}
}
#elif SC==2
{c=sea(vec2(s.x,s.y*.80+.03));c=mix(c,vec3(dot(c,vec3(.3,.6,.1)))*vec3(.82,.95,1.2),.45)*.95;
}
#elif SC==3
{float hz=.70;c=mix(vec3(.010,.018,.050),vec3(.055,.085,.17),smoothstep(0.,hz,p.y));c+=vec3(.16,.13,.14)*exp(-abs(p.y-hz)*7.)*.55;
  for(int i=0;i<3;i++){float g=5.+float(i)*3.5;vec2 e=vec2(p.x+T*.004*(1.+float(i))+float(i)*.37,p.y)*g;vec2 ei=floor(e);float r=h(ei+float(i)*9.);vec2 o=(vec2(h(ei+2.),h(ei+5.))-.5)*.4;float rd=.10+.16*h(ei+7.);float dd=length(fract(e)-.5-o);float ba=smoothstep(.30,.05,abs(p.y-.60));vec3 bc=r>.9?vec3(1.,.45,.25):r>.72?vec3(.45,.62,1.):vec3(1.,.74,.42);c+=bc*step(.52,r)*(smoothstep(rd,rd-.05,dd)*.10+smoothstep(.03,.0,abs(dd-rd+.03))*.05)*ba*(.8+.2*sin(T*.9+r*60.));}
}
#elif SC==4
{float cl=fbm(vec2(p.x*1.5+T*.02,p.y*3.4)+.6*fbm(vec2(p.x*2.6-T*.015,p.y*4.)));c=mix(vec3(.10,.14,.17),vec3(.40,.47,.50),smoothstep(.25,.8,cl)*.75);c=mix(c,vec3(.62,.66,.62),exp(-abs(p.y-.66)*7.)*.55);float hl=.68-.10*fbm(vec2(p.x*1.5+4.,2.));c=mix(c,vec3(.19,.25,.27),smoothstep(hl,hl+.004,p.y)*.85);
  if(p.y>.72){float d=(p.y-.72)/.28,z=1./(d+.06);float r=n(vec2(p.x*7.*z*.4+T*.5,z*9.+T*.6));c=mix(vec3(.42,.47,.46),vec3(.13,.18,.19),smoothstep(0.,.6,d))*(.7+.55*r);}
  float rn=0.;for(int i=0;i<2;i++){float g=1.+float(i);rn+=smoothstep(.72,.98,n(vec2((p.x+p.y*.16)*(130.+90.*g),p.y*(5.+3.*g)-T*(11.+5.*g)))*(.72+.5*n(vec2(p.x*9.,T*.7+g))));}c+=vec3(.7,.8,.85)*rn*.20;
}
#elif SC==5
{float hz=.70;c=mix(vec3(.045,.075,.17),vec3(.36,.30,.42),smoothstep(.0,.48,p.y));c=mix(c,vec3(.93,.60,.44),smoothstep(.34,.70,p.y)*.85);c+=vec3(1.,.70,.42)*exp(-length((p-vec2(-.12*a,hz))*vec2(.8,1.7))*4.)*.45;
  float cl=smoothstep(.44,.76,fbm(vec2(p.x*1.4-T*.008,p.y*7.)));c=mix(c,mix(vec3(.25,.25,.42),vec3(.98,.66,.56),smoothstep(.15,.6,p.y)),cl*.5*(1.-smoothstep(.58,.68,p.y)));
  float sk=hz-.015-.085*step(.35,h(vec2(floor(p.x*13.),3.)))*h(vec2(floor(p.x*13.),7.))-.03*h(vec2(floor(p.x*31.),2.));c=mix(c,vec3(.20,.18,.28),smoothstep(sk-.001,sk+.001,p.y)*.85);vec2 wi=vec2(p.x*95.,p.y*80.);c+=vec3(1.,.76,.42)*step(.86,h(floor(wi)))*step(sk+.008,p.y)*step(p.y,hz)*smoothstep(.45,.2,max(abs(fract(wi.x)-.5),abs(fract(wi.y)-.5)))*.6;
  if(p.y>hz){float d=(p.y-hz)/(1.-hz),z=1./(d+.06);float r0=n(vec2(p.x*8.*z*.35+T*.10,z*9.+T*.5));c=mix(vec3(.62,.44,.42),vec3(.10,.12,.22),smoothstep(0.,.55,d))*(.78+.42*r0);}
}
#elif SC==6
{c=mix(vec3(.012,.022,.065),vec3(.09,.11,.20),smoothstep(.0,.72,p.y));c+=stars(p+vec2(T*.0008,0.),34.)*vec3(.9,.95,1.)*(1.-smoothstep(.35,.62,p.y));c+=vec3(.30,.16,.10)*exp(-abs(p.y-.72)*6.)*.6;
  for(int i=0;i<3;i++){float f=float(i),sc=17.-f*4.5,x=p.x*sc+f*5.3,ci=floor(x),fx=abs(fract(x)-.5),ht=(.10+.085*h(vec2(ci,f+2.)))*(1.+f*.45);float ty=.735+f*.03-ht;float yy=(p.y-ty)/ht;float jag=.06*abs(fract(yy*7.)-.5);float e=step(0.,yy)*smoothstep(.012,-.012,fx-(yy*.44+jag*step(.08,yy)));e=max(e,smoothstep(.72+f*.03,.735+f*.03,p.y));c=mix(c,mix(vec3(.150,.140,.220),vec3(.075,.075,.125),f*.5),e);}c+=vec3(.15,.125,.155)*smoothstep(.56,.84,p.y)*(.75+.4*fbm(vec2(p.x*2.-T*.02,p.y*7.)));
}
#else
{c=mix(vec3(.25,.38,.58),vec3(1.,.80,.52),smoothstep(.05,.60,p.y));vec2 S=vec2(a>1.?-.05*a:.0,.545);float ds=length((p-S)*vec2(1.,1.3));c+=vec3(1.,.72,.36)*exp(-ds*4.5)*.55+vec3(1.,.95,.8)*exp(-ds*26.)*.8;
  float cl=smoothstep(.46,.76,fbm(vec2(p.x*1.5-T*.01,p.y*7.)));c=mix(c,vec3(1.,.86,.72),cl*.45*(1.-smoothstep(.4,.55,p.y)));
  for(int i=0;i<3;i++){float f=float(i),b=.60+f*.055;float hl=b-.07*(fbm(vec2(p.x*(2.2-f*.4)+f*9.,1.))-.2)-.014*n(vec2(p.x*(70.-f*16.),f))*(1.+f*.3);c=mix(c,mix(vec3(.60,.58,.50),vec3(.17,.26,.18),f*.5),smoothstep(hl-.001,hl+.002,p.y));float fo=fbm(vec2(p.x*2.-T*(.02+.01*f)+f*4.,p.y*9.));c=mix(c,vec3(1.,.87,.68),smoothstep(.30,.75,fo)*exp(-abs(p.y-b-.035)*24.)*.75);}
  float d=smoothstep(.74,1.,p.y);c=mix(c,mix(vec3(.50,.50,.28),vec3(.10,.16,.09),d),smoothstep(.735,.76,p.y)*.9);}
#endif
 return c;}
void main(){vec2 s=gl_FragCoord.xy/R;s.y=1.-s.y;vec3 c=vol(s);c=c/(1.+max(c-.75,0.)*.8);c*=1.-.28*pow(length(s-.5)*1.25,2.4);c+=(h(gl_FragCoord.xy+fract(T))-.5)*.014;gl_FragColor=vec4(c,Z.z);}`;

    /*
     * People and things. A person has the height 1 and y points upwards. Only hips, neck, hands and feet are given,
     * knees and elbows are calculated (bend), so that they always bend in the right direction.
     */
    const figures = (() => {
        let c,
            T,
            rimColor,
            bodyColor,
            light = [0.012, 0.012],
            SG = 1;
        const { sin, cos, hypot, PI, sqrt, max, min, abs } = Math,
            mix = (a, b, k) => a + (b - a) * k;
        const limb = (p, a, b, w, v) => {
            const dx = b[0] - a[0],
                dy = b[1] - a[1],
                l = hypot(dx, dy) || 1,
                nx = -dy / l,
                ny = dx / l;
            p.moveTo(a[0] - nx * w, a[1] - ny * w);
            p.lineTo(b[0] - nx * v, b[1] - ny * v);
            p.lineTo(b[0] + nx * v, b[1] + ny * v);
            p.lineTo(a[0] + nx * w, a[1] + ny * w);
            p.closePath();
            p.moveTo(a[0] + w, a[1]);
            p.arc(a[0], a[1], w, 0, 7);
            p.moveTo(b[0] + v, b[1]);
            p.arc(b[0], b[1], v, 0, 7);
        };
        const bend = (a, b, l, m, s) => {
            let dx = b[0] - a[0],
                dy = b[1] - a[1],
                d = min(hypot(dx, dy), (l + m) * 0.998) || 0.01;
            const h = hypot(dx, dy) || 0.01;
            dx /= h;
            dy /= h;
            const e = (l * l - m * m + d * d) / (2 * d),
                k = sqrt(max(l * l - e * e, 0)) * s;
            return [
                [a[0] + dx * e - dy * k, a[1] + dy * e + dx * k],
                [a[0] + dx * d, a[1] + dy * d],
            ];
        };
        const fill = (p, col) => {
            c.save();
            c.translate(light[0] * SG, light[1]);
            c.fillStyle = rimColor;
            c.fill(p);
            c.restore();
            c.fillStyle = col || bodyColor;
            c.fill(p);
        };
        const polygon = (pts, col) => {
            const p = new Path2D();
            pts.forEach((a, i) => (i ? p.lineTo(a[0], a[1]) : p.moveTo(a[0], a[1])));
            p.closePath();
            fill(p, col);
        };
        const line = (pts, w, col) => {
            c.beginPath();
            pts.forEach((a, i) => (i ? c.lineTo(a[0], a[1]) : c.moveTo(a[0], a[1])));
            c.lineWidth = w;
            c.strokeStyle = col || bodyColor;
            c.lineJoin = c.lineCap = 'round';
            c.stroke();
        };
        // o: hip,neck,h1,h2 hands,f1,f2 feet,face 1/-1 (knees bend to the front, elbows to the back),look,gear; front: shoulder offset when seen from the front
        const LEG = [0.255, 0.245],
            ARM = [0.186, 0.16];
        function person(o) {
            const p = new Path2D(),
                H = o.hip,
                N = o.neck,
                a = Math.atan2(N[1] - H[1], N[0] - H[0]),
                ax = cos(a),
                ay = sin(a),
                S = [N[0] - ax * 0.04, N[1] - ay * 0.04],
                F = o.face || 1,
                w = o.front || 0,
                st = [];
            const leg = (f, k, t, x, ph) => {
                const h = [H[0] + x * 0.5, H[1]],
                    kk = k === undefined ? F : k,
                    [n, e] = bend(h, f, LEG[0], LEG[1], kk);
                limb(p, h, n, 0.06, 0.043);
                limb(p, [mix(n[0], e[0], 0.02), mix(n[1], e[1], 0.02)], [mix(n[0], e[0], 0.38), mix(n[1], e[1], 0.38)], 0.043, 0.041);
                limb(p, [mix(n[0], e[0], 0.38), mix(n[1], e[1], 0.38)], e, 0.041, 0.027);
                const T0 = t === undefined ? (F > 0 ? 0 : PI) : t,
                    cx = cos(T0),
                    cy = sin(T0);
                p.moveTo(e[0] + 0.027, e[1]);
                p.arc(e[0], e[1], 0.027, 0, 7);
                limb(p, [e[0] - cx * 0.022, e[1] - cy * 0.022 - 0.01], [e[0] + cx * 0.095, e[1] + cy * 0.095 - 0.014], 0.025, 0.016);
                st.push([n, e, 0.55, 0.038]);
            };
            const arm = (h, k, x) => {
                const s0 = [S[0] - ay * x, S[1] + ax * x],
                    kk = k === undefined ? -F : k,
                    [n, e] = bend(s0, h, ARM[0], ARM[1], kk);
                limb(p, s0, n, 0.043, 0.033);
                limb(p, n, e, 0.034, 0.023);
                p.moveTo(e[0] + 0.027, e[1]);
                p.ellipse(e[0], e[1], 0.027, 0.025, 0, 0, 7);
                st.push([n, e, 0.4, 0.03]);
            };
            leg(o.f2, o.k2, o.t2, -w);
            arm(o.h2, o.e2, w);
            if (o.pack) {
                const n = [-ay * F, ax * F],
                    b = [mix(H[0], N[0], 0.28) + n[0] * 0.095, mix(H[1], N[1], 0.28) + n[1] * 0.095],
                    t = [mix(H[0], N[0], 0.9) + n[0] * 0.095, mix(H[1], N[1], 0.9) + n[1] * 0.095];
                limb(p, b, t, 0.072, 0.058);
            }
            const v = o.vest ? 0.012 : 0,
                wd = w * (o.fem ? 0.28 : 0.38) + (o.wide || 0),
                M = [mix(H[0], N[0], 0.45), mix(H[1], N[1], 0.45)],
                wa = o.fem ? 0.056 : 0.068;
            limb(p, H, M, (o.fem ? 0.073 : 0.068) + wd, wa + v + wd);
            limb(p, M, [N[0] - ax * 0.085, N[1] - ay * 0.085], wa + v + wd, (o.fem ? 0.064 : 0.078) + v + wd);
            if (o.fem && !w) {
                const b = [mix(H[0], N[0], 0.64) + ay * F * 0.03, mix(H[1], N[1], 0.64) - ax * F * 0.03];
                limb(p, b, [mix(H[0], N[0], 0.72) + ay * F * 0.022, mix(H[1], N[1], 0.72) - ax * F * 0.022], 0.05, 0.046);
            }
            if (o.wide && !w) {
                const b = [mix(H[0], N[0], 0.28) + ay * F * 0.022, mix(H[1], N[1], 0.28) - ax * F * 0.022];
                p.moveTo(b[0] + 0.082, b[1]);
                p.arc(b[0], b[1], 0.082, 0, 7);
            }
            if (w) limb(p, [S[0] - ay * w, S[1] + ax * w], [S[0] + ay * w, S[1] - ax * w], 0.045, 0.045);
            const l = o.look === undefined ? a : o.look,
                z = o.hs || 1,
                C = [N[0] + cos(l) * 0.082 * z, N[1] + sin(l) * 0.082 * z];
            limb(p, [N[0] - ax * 0.03, N[1] - ay * 0.03], C, 0.036, 0.034);
            const tl = l - PI / 2,
                ct = cos(tl),
                sn = sin(tl),
                at = (x, y) => [C[0] + (x * F * ct - y * sn) * z, C[1] + (x * F * sn + y * ct) * z];
            if (w) {
                p.moveTo(C[0] + 0.056 * z, C[1]);
                p.ellipse(C[0], C[1], 0.056 * z, 0.07 * z, tl, 0, 7);
            } else {
                p.moveTo(C[0] + 0.06 * z, C[1]);
                p.ellipse(...at(-0.006, 0.012), 0.062 * z, 0.058 * z, tl, 0, 7);
                const f = [
                    at(0.05, 0.03),
                    at(0.056, 0.006),
                    at(0.07, -0.012),
                    at(0.058, -0.02),
                    at(0.056, -0.05),
                    at(0.036, -0.068),
                    at(-0.01, -0.05),
                    at(-0.02, 0.02),
                ];
                let A = 0;
                f.forEach((u, i) => {
                    const v = f[(i + 1) % 8];
                    A += u[0] * v[1] - v[0] * u[1];
                });
                if (A < 0) f.reverse();
                f.forEach((u, i) => (i ? p.lineTo(u[0], u[1]) : p.moveTo(u[0], u[1])));
                p.closePath();
            }
            if (o.helmet == 2) {
                const K = at(-0.006, 0.02);
                p.moveTo(K[0] + 0.084 * z * ct, K[1] + 0.084 * z * sn);
                p.ellipse(K[0], K[1], 0.082 * z, 0.066 * z, tl, 0, PI);
            } else if (o.helmet) {
                const K = at(-0.004, 0.018);
                p.moveTo(K[0] + 0.078 * z * ct, K[1] + 0.078 * z * sn);
                p.ellipse(K[0], K[1], 0.076 * z, 0.072 * z, tl, 0, PI);
                const B = at(w ? 0 : 0.014, 0.02);
                p.moveTo(B[0] + 0.098 * z * ct, B[1] + 0.098 * z * sn);
                p.ellipse(B[0], B[1], 0.096 * z, 0.016 * z, tl, 0, 7);
            }
            if (o.hair) {
                const hr = o.hair,
                    K = at(w ? 0 : -0.014, 0.012),
                    sw = 0.012 * sin(T * 1.9 + H[0] * 7);
                if (!o.helmet) {
                    p.moveTo(K[0] + 0.068 * z, K[1]);
                    p.ellipse(K[0], K[1], (w ? 0.063 : 0.068) * z, (w ? 0.074 : 0.067) * z, tl, 0, 7);
                }
                if (hr == 2) {
                    limb(p, at(-0.058, -0.004), at(-0.098, -0.04), 0.022 * z, 0.026 * z);
                    limb(p, at(-0.098, -0.04), at(-0.108 + sw, -0.135), 0.026 * z, 0.011 * z);
                }
                if (hr == 3) {
                    const B = at(-0.078, o.helmet ? -0.022 : 0.03);
                    p.moveTo(B[0] + 0.034 * z, B[1]);
                    p.arc(B[0], B[1], 0.034 * z, 0, 7);
                }
                if (hr == 4)
                    for (const k of w ? [-1, 1] : [0]) {
                        limb(
                            p,
                            at(w ? k * 0.046 : -0.034, 0.0),
                            at(w ? k * 0.058 : -0.05 + sw * 0.5, -0.098),
                            (w ? 0.026 : 0.042) * z,
                            (w ? 0.024 : 0.034) * z,
                        );
                    }
                if (hr == 5) {
                    const B = [
                        [-0.056, -0.02],
                        [-0.078, -0.07],
                        [-0.088 + sw * 0.5, -0.125],
                        [-0.092 + sw, -0.18],
                    ];
                    for (let i = 0; i < 3; i++) limb(p, at(...B[i]), at(...B[i + 1]), 0.024 * z, 0.017 * z);
                }
            }
            if (o.beard) {
                const B = at(w ? 0 : 0.03, -0.056);
                p.moveTo(B[0] + 0.04 * z, B[1]);
                p.ellipse(B[0], B[1], (w ? 0.044 : 0.038) * z, 0.034 * z, tl, 0, 7);
            }
            leg(o.f1, o.k1, o.t1, w);
            arm(o.h1, o.e1, -w);
            fill(p, o.col);
            if (o.ref) {
                c.strokeStyle = o.ref;
                c.lineCap = 'butt';
                const band = (A, B, k, w) => {
                    const x = mix(A[0], B[0], k),
                        y = mix(A[1], B[1], k),
                        d = hypot(B[0] - A[0], B[1] - A[1]) || 1,
                        nx = (-(B[1] - A[1]) / d) * w,
                        ny = ((B[0] - A[0]) / d) * w;
                    c.beginPath();
                    c.moveTo(x - nx, y - ny);
                    c.lineTo(x + nx, y + ny);
                    c.lineWidth = 0.015;
                    c.stroke();
                };
                band(H, N, 0.28, 0.066 + wd);
                band(H, N, 0.58, 0.07 + v + wd);
                st.forEach((s) => band(s[0], s[1], s[2], s[3] * 0.85));
            }
            return { S, C };
        }
        const at = (x, y, z, f) => {
            c.save();
            c.translate(x, y);
            c.scale(z, z);
            f();
            c.restore();
        };
        const group = (x, y, s, d, f, r) => {
            c.save();
            c.translate(x, y);
            c.scale(s * d, -s);
            if (r) c.rotate(r);
            SG = d;
            f();
            c.restore();
            SG = 1;
        };
        const wave = (W, y, H, amp, sp, col, hi) => {
            c.beginPath();
            c.moveTo(0, H);
            for (let x = 0; x <= W + 12; x += 12) c.lineTo(x, y + amp * (sin(x * 0.012 + T * sp) + 0.5 * sin(x * 0.029 - T * sp * 1.3)));
            c.lineTo(W, H);
            c.closePath();
            c.fillStyle = col;
            c.fill();
            if (hi) {
                c.beginPath();
                for (let x = 0; x <= W + 12; x += 12) {
                    const Y = y + amp * (sin(x * 0.012 + T * sp) + 0.5 * sin(x * 0.029 - T * sp * 1.3));
                    x ? c.lineTo(x, Y) : c.moveTo(x, Y);
                }
                c.strokeStyle = hi;
                c.lineWidth = 1.4;
                c.stroke();
            }
        };
        const ground = (W, H, f, col) => {
            c.beginPath();
            c.moveTo(0, H);
            for (let x = 0; x <= W + 10; x += 10) c.lineTo(x, f(x));
            c.lineTo(W, H);
            c.closePath();
            const g = c.createLinearGradient(0, H * 0.7, 0, H);
            g.addColorStop(0, col);
            g.addColorStop(1, '#020308');
            c.fillStyle = g;
            c.fill();
        };
        const S = [
            // 0 water rescue
            (W, H, u, g, L, R, ph) => {
                if (!ph) L += u * 0.1;
                rimColor = 'rgba(255,176,110,.85)';
                bodyColor = '#070d1a';
                light = [0.01, 0.012];
                group(
                    R,
                    g + u * 0.04,
                    u,
                    -1,
                    () => {
                        polygon([
                            [-1.3, -0.5],
                            [-1.1, 0.02],
                            [-0.5, 0.07],
                            [0.3, 0.05],
                            [0.75, -0.02],
                            [1.1, -0.12],
                            [1.3, -0.5],
                        ]);
                        const p = new Path2D();
                        limb(p, [-0.34, 0.0], [-0.25, 0.62], 0.022, 0.022);
                        limb(p, [0.34, 0.0], [0.25, 0.62], 0.022, 0.022);
                        limb(p, [-0.31, 0.18], [0.27, 0.52], 0.012, 0.012);
                        limb(p, [0.31, 0.18], [-0.27, 0.52], 0.012, 0.012);
                        limb(p, [-0.42, 0.63], [0.42, 0.63], 0.028, 0.028);
                        limb(p, [0.4, 0.63], [0.4, 0.88], 0.011, 0.011);
                        limb(p, [0.12, 0.88], [0.4, 0.88], 0.011, 0.011);
                        limb(p, [-0.36, 0.63], [-0.36, 1.42], 0.016, 0.016);
                        limb(p, [-0.02, 0.63], [-0.02, 1.36], 0.014, 0.014);
                        fill(p);
                        polygon([
                            [-0.5, 1.38],
                            [-0.2, 1.6],
                            [0.1, 1.34],
                        ]);
                        pole([-0.36, 1.5], [-0.36, 1.95]);
                        const f = [];
                        for (let i = 0; i <= 8; i++) f.push([-0.36 - i * 0.05, 1.93 + (0.02 * sin(T * 4 - i * 0.8) * i) / 5]);
                        for (let i = 8; i >= 0; i--) f.push([-0.36 - i * 0.05, 1.72 + (0.02 * sin(T * 4 - i * 0.8) * i) / 5]);
                        polygon(f, '#7d1418');
                        const k = 0.03 * sin(T * 0.7);
                        person({
                            hair: 1,
                            wide: 0.008,
                            hip: [0.18, 1.185],
                            neck: [0.2 + k * 0.3, 1.5],
                            h1: [0.335 + k, 1.565],
                            h2: [0.325 + k, 1.55],
                            f1: [0.25, 0.695],
                            f2: [0.12, 0.695],
                            look: 1.5,
                        });
                        line(
                            [
                                [0.31 + k, 1.585],
                                [0.39 + k, 1.585 + k * 0.3],
                            ],
                            0.045,
                        );
                    },
                    0,
                );
                const b = sin(T * 1.1) * 0.03;
                wave(W, g - u * 0.02, H, u * 0.025, 1.1, 'rgba(10,26,54,.75)', 'rgba(255,190,140,.25)');
                group(
                    L - u * 0.12,
                    g + u * (0.02 + b),
                    u * 0.92,
                    1,
                    () => {
                        person({
                            fem: 1,
                            hair: 2,
                            hip: [-0.42, 0.585],
                            neck: [-0.38, 0.9],
                            h1: [-0.13, 0.66],
                            h2: [-0.15, 0.64],
                            f1: [-0.36, 0.1],
                            f2: [-0.5, 0.1],
                            look: 1.5,
                            helmet: 1,
                            vest: 1,
                            ref: 'rgba(255,225,190,.55)',
                        });
                        const p = new Path2D();
                        limb(p, [-0.14, 0.16], [-0.14, 0.52], 0.055, 0.05);
                        limb(p, [-0.14, 0.55], [-0.08, 0.64], 0.02, 0.02);
                        fill(p);
                        const e = 0.02 * sin(T * 1.7);
                        person({
                            hip: [0.46, 0.36],
                            neck: [0.735, 0.5 + e],
                            h1: [1.0, 0.285 + e],
                            h2: [0.88, 0.27],
                            f1: [0.42, 0.16],
                            f2: [0.24, 0.15],
                            look: 0.75,
                            t1: 3.4,
                            t2: 3.4,
                            helmet: 1,
                            vest: 1,
                            ref: 'rgba(255,225,190,.55)',
                        });
                        const h = new Path2D();
                        limb(h, [-0.92, 0.17], [0.62, 0.17], 0.088, 0.088);
                        limb(h, [0.62, 0.17], [1.0, 0.3], 0.088, 0.05);
                        fill(h);
                        polygon([
                            [-0.86, 0.12],
                            [0.7, 0.12],
                            [0.9, 0.2],
                            [0.5, -0.1],
                            [-0.84, -0.1],
                        ]);
                        line(
                            [
                                [-0.9, 0.215],
                                [0.62, 0.215],
                                [0.93, 0.315],
                            ],
                            0.01,
                            'rgba(255,190,140,.45)',
                        );
                        const m = new Path2D();
                        limb(m, [-1.02, 0.36], [-1.02, 0.2], 0.065, 0.05);
                        limb(m, [-1.02, 0.2], [-1.03, -0.1], 0.03, 0.03);
                        fill(m);
                        // swimmer
                        const s = new Path2D();
                        limb(s, [1.3, 0.02], [1.03, 0.265 + e], 0.04, 0.026);
                        limb(s, [1.32, -0.08], [1.38, -0.02], 0.09, 0.07);
                        s.moveTo(1.43, 0.1);
                        s.ellipse(1.37, 0.1, 0.06, 0.066, 0, 0, 7);
                        fill(s);
                    },
                    b * 0.9,
                );
                wave(W, g + u * 0.06, H, u * 0.03, 1.5, '#0a1a36', 'rgba(255,190,140,.45)');
                wave(W, g + u * 0.2, H, u * 0.035, 1.9, '#060f22', 'rgba(140,180,240,.22)');
            },
            // 1 fire
            (W, H, u, g, L, R, ph) => {
                rimColor = 'rgba(255,140,50,.95)';
                bodyColor = '#0c0708';
                light = [0.016, 0.008];
                ground(W, H, () => g - u * 0.02, '#0b0607');
                group(R, g, u, 1, () => {
                    rimColor = 'rgba(255,120,40,.4)';
                    light = [0, 0.01];
                    c.fillStyle = '#0b0607';
                    const p = new Path2D();
                    p.moveTo(-0.55, 0);
                    p.lineTo(-0.55, 1.45);
                    p.lineTo(-0.1, 1.95);
                    p.lineTo(0.3, 1.52);
                    p.lineTo(0.42, 1.6);
                    p.lineTo(0.55, 1.42);
                    p.lineTo(1.5, 1.42);
                    p.lineTo(1.5, 0);
                    p.closePath();
                    for (const [x, y] of [
                        [-0.36, 0.95],
                        [0.0, 0.95],
                        [0.72, 0.95],
                        [1.08, 0.95],
                        [0.0, 0.35],
                        [0.72, 0.35],
                        [1.08, 0.35],
                        [-0.2, 1.48],
                    ]) {
                        p.moveTo(x, y);
                        p.lineTo(x + 0.2, y);
                        p.lineTo(x + 0.2, y + 0.27);
                        p.lineTo(x, y + 0.27);
                        p.closePath();
                    }
                    c.fill(p, 'evenodd');
                    for (const [x, y] of [
                        [-0.36, 0.95],
                        [0.0, 0.95],
                        [0.72, 0.95],
                        [1.08, 0.95],
                        [0.72, 0.35],
                    ]) {
                        c.fillStyle = `rgba(255,${(120 + 40 * sin(T * 3 + x * 9)) | 0},30,${0.28 + 0.14 * sin(T * 5.3 + x * 7 + y)})`;
                        c.fillRect(x, y, 0.2, 0.27);
                    }
                    rimColor = 'rgba(255,150,60,.95)';
                    light = [0.014, 0.01];
                    const A = [-0.98, 0],
                        B = [-0.42, 1.22],
                        r = (k, o) => [mix(A[0], B[0], k) + o * 0.9, mix(A[1], B[1], k) - o * 0.42];
                    for (const o of [-0.05, 0.05]) line([r(0, o), r(1, o)], 0.02);
                    for (let i = 1; i < 14; i++) line([r(i / 14, -0.05), r(i / 14, 0.05)], 0.013);
                    const s = (T * 0.45) % 1,
                        st = Math.floor(T * 0.45) % 2,
                        z = 0.36 + 0.02 * sin(T * 2.8),
                        e = 0.03 * sin(T * 2.8);
                    const P = (k) => r(k, -0.04);
                    person({
                        hip: [P(z)[0] - 0.15, P(z)[1] + 0.1],
                        neck: [P(z)[0] - 0.05, P(z)[1] + 0.42],
                        h1: P(z + 0.34 + e),
                        h2: P(z + 0.28 - e),
                        f1: P(z - 0.19 + e),
                        f2: P(z - 0.27 - e),
                        look: 1.75,
                        helmet: 1,
                        pack: 1,
                        ref: 'rgba(255,220,120,.75)',
                    });
                });
                group(L, g, u, 1, () => {
                    const k = 0.008 * sin(T * 9),
                        j = 0.02 * sin(T * 1.3);
                    rimColor = 'rgba(255,150,60,.95)';
                    light = [0.016, 0.008];
                    line(
                        [
                            [-1.7, 0.03],
                            [-1.2, 0.035],
                            [-0.8, 0.06],
                            [-0.55, 0.3],
                            [-0.25, 0.5],
                            [0.2, 0.56 + k],
                            [0.62, 0.68 + j],
                        ],
                        0.05,
                    );
                    line(
                        [
                            [-1.7, 0.045],
                            [-1.2, 0.05],
                            [-0.8, 0.075],
                            [-0.55, 0.315],
                            [-0.25, 0.515],
                            [0.2, 0.575 + k],
                        ],
                        0.008,
                        'rgba(255,150,60,.5)',
                    );
                    person({
                        wide: 0.01,
                        hip: [-0.46, 0.475],
                        neck: [-0.33, 0.775],
                        h1: [-0.1, 0.54],
                        h2: [-0.3, 0.46],
                        f1: [-0.28, 0.03],
                        f2: [-0.68, 0.03],
                        look: 1.2,
                        helmet: 1,
                        pack: 1,
                        ref: 'rgba(255,220,120,.75)',
                    });
                    person({
                        fem: 1,
                        hair: 2,
                        hip: [0.1, 0.465],
                        neck: [0.24, 0.765],
                        h1: [0.55, 0.655 + j],
                        h2: [0.32, 0.585 + k],
                        f1: [0.36, 0.03],
                        f2: [-0.12, 0.03],
                        look: 1.2,
                        helmet: 1,
                        pack: 1,
                        ref: 'rgba(255,220,120,.75)',
                    });
                    line(
                        [
                            [0.5, 0.645 + j],
                            [0.7, 0.7 + j],
                        ],
                        0.035,
                    );
                });
                const x0 = L + u * 0.72,
                    y0 = g - u * (0.71 + 0.02 * sin(T * 1.3)),
                    x1 = R + u * 0.1,
                    y1 = g - u * 1.35,
                    mx = (x0 + x1) / 2,
                    my = min(y0, y1) - u * 0.62;
                c.globalCompositeOperation = 'screen';
                for (let i = 0; i < 300; i++) {
                    const a = (i * 0.618) % 1,
                        t = (T * 0.9 + a * 7.3 + i * 0.0571) % 1,
                        o = (((i * 0.377) % 1) - 0.5) * u * 0.26 * t * t,
                        B = (a, b, d) => (1 - t) * (1 - t) * a + 2 * t * (1 - t) * b + t * t * d,
                        x = B(x0, mx, x1),
                        y = B(y0, my, y1) + o,
                        e = 1 - t * 0.55;
                    const dx = 2 * (1 - t) * (mx - x0) + 2 * t * (x1 - mx),
                        dy = 2 * (1 - t) * (my - y0) + 2 * t * (y1 - my),
                        l = hypot(dx, dy),
                        n = u * 0.17;
                    c.strokeStyle = `rgba(${(190 + 50 * t) | 0},${(205 - 10 * t) | 0},${(235 - 60 * t) | 0},${0.17 * e})`;
                    c.lineWidth = u * (0.012 + 0.022 * t);
                    c.lineCap = 'round';
                    c.beginPath();
                    c.moveTo(x, y);
                    c.lineTo(x + (dx / l) * n, y + (dy / l) * n);
                    c.stroke();
                }
                c.globalCompositeOperation = 'source-over';
            },
            // 2 mountain rescue
            (W, H, u, g, L, R) => {
                rimColor = 'rgba(255,205,170,.8)';
                bodyColor = '#0a0f1e';
                light = [0.01, 0.013];
                group(R, g, u, 1, () => {
                    polygon([
                        [-0.55, -0.6],
                        [-0.5, 0.0],
                        [-0.38, 0.22],
                        [-0.42, 0.5],
                        [-0.28, 0.78],
                        [-0.33, 1.05],
                        [-0.2, 1.32],
                        [-0.08, 1.42],
                        [0.5, 1.46],
                        [1.0, 1.58],
                        [1.6, 1.7],
                        [1.6, -0.6],
                    ]);
                    const wall = (Y) => {
                        const P = [
                            [-0.5, 0],
                            [-0.38, 0.22],
                            [-0.42, 0.5],
                            [-0.28, 0.78],
                            [-0.33, 1.05],
                            [-0.2, 1.32],
                        ];
                        for (let i = 0; i < 5; i++)
                            if (Y <= P[i + 1][1]) return mix(P[i][0], P[i + 1][0], (Y - P[i][1]) / (P[i + 1][1] - P[i][1]));
                        return -0.2;
                    };
                    const y = 0.52 + 0.09 * sin(T * 0.5),
                        s = 0.012 * sin(T * 1.1),
                        hp = [wall(y) - 0.34 + s, y],
                        F1 = [wall(y + 0.1) - 0.035, y + 0.1],
                        F2 = [wall(y - 0.1) - 0.035, y - 0.1],
                        nk = [hp[0] - 0.1, hp[1] + 0.3],
                        g1 = [hp[0] + 0.13, hp[1] + 0.29],
                        g2 = [hp[0] + 0.02, hp[1] - 0.06];
                    const k = 0.018 * sin(T * 1.0),
                        a1 = [0.01 + k, 1.7],
                        a2 = [0.16 - k, 1.64];
                    line([[0.95, 1.58], [0.4, 1.6], a2, a1, [-0.2, 1.345], g1, [hp[0] + 0.05, hp[1] + 0.04]], 0.01, 'rgba(255,220,190,.8)');
                    line(
                        [[hp[0] + 0.05, hp[1] + 0.04], g2, [hp[0] + 0.03, y - 0.45], [hp[0] + 0.06 + s, -0.35]],
                        0.01,
                        'rgba(255,220,190,.8)',
                    );
                    person({
                        fem: 1,
                        hair: 2,
                        hip: hp,
                        neck: nk,
                        h1: g1,
                        h2: g2,
                        f1: F1,
                        f2: F2,
                        t1: 1.45,
                        t2: 1.45,
                        look: 1.62,
                        helmet: 1,
                        pack: 1,
                        ref: 'rgba(255,225,200,.5)',
                    });
                    person({
                        face: -1,
                        hip: [0.33, 1.7],
                        neck: [0.2, 1.985],
                        h1: a1,
                        h2: a2,
                        f1: [0.04, 1.475],
                        f2: [0.56, 1.5],
                        t2: -0.1,
                        look: 1.95,
                        helmet: 1,
                        ref: 'rgba(255,225,200,.5)',
                    });
                });
                const gr = (x) => g + u * (0.02 - ((0.1 * (x - L)) / u) * 0.5) + u * 0.02 * sin(x * 0.03) + max(0, x - L - u * 1.25) * 0.9;
                ground(W, H, (x) => min(H, gr(x)), '#0a0f1e');
                group(
                    L - u * 0.05,
                    g + u * 0.02,
                    u,
                    1,
                    () => {
                        const w = T * 3.2,
                            f = (p, x) => [x + 0.15 * cos(w + p), 0.035 + max(0, -sin(w + p)) * 0.07],
                            tt = (p) => -0.55 * max(0, -sin(w + p)) * (cos(w + p) < 0.2 ? 1 : 0.2),
                            b = 0.012 * abs(sin(w));
                        const m = (x, p, h, k) =>
                            person({
                                ...k,
                                hip: [x + 0.02, 0.505 + b],
                                neck: [x + 0.06, 0.815 + b],
                                h1: [x + h, 0.455 + b],
                                h2: [x + h - 0.01, 0.465 + b],
                                f1: f(p, x),
                                f2: f(p + PI, x),
                                t1: tt(p),
                                t2: tt(p + PI),
                                look: 1.45,
                                helmet: 1,
                                pack: 1,
                                ref: 'rgba(255,225,200,.5)',
                            });
                        m(-0.76, 0, 0.11, { fem: 1, hair: 3 });
                        const p = new Path2D();
                        limb(p, [-0.62, 0.44 + b], [0.6, 0.44 + b], 0.016, 0.016);
                        limb(p, [-0.42, 0.5 + b], [0.28, 0.51 + b], 0.06, 0.075);
                        p.moveTo(0.45, 0.54 + b);
                        p.ellipse(0.39, 0.54 + b, 0.058, 0.062, 0, 0, 7);
                        fill(p);
                        for (const x of [-0.3, -0.05, 0.2])
                            line(
                                [
                                    [x, 0.44 + b],
                                    [x, 0.58 + b],
                                ],
                                0.014,
                                'rgba(255,225,200,.5)',
                            );
                        m(0.7, 1.3, -0.07, { wide: 0.008 });
                    },
                    0.05,
                );
            },
            // 3 first aid
            (W, H, u, g, L, R, ph, l) => {
                if (!ph) L += u * 0.1;
                const bl = 0.5 + 0.5 * sin(T * 5.2),
                    b2 = 0.5 + 0.5 * sin(T * 5.2 + 2.2);
                rimColor = `rgba(${(110 + 40 * bl) | 0},${(170 + 30 * bl) | 0},255,${0.55 + 0.4 * bl})`;
                bodyColor = '#060a16';
                light = [0.014, 0.01];
                ground(W, H, () => g, '#070b17');
                const gl = (x, y, r, a) => {
                    const k = c.createRadialGradient(x, y, 0, x, y, r);
                    k.addColorStop(0, `rgba(120,190,255,${a})`);
                    k.addColorStop(0.12, `rgba(50,120,255,${a * 0.55})`);
                    k.addColorStop(1, 'rgba(20,60,255,0)');
                    c.globalCompositeOperation = 'screen';
                    c.fillStyle = k;
                    c.fillRect(x - r, y - r, 2 * r, 2 * r);
                    c.globalCompositeOperation = 'source-over';
                };
                gl(R + u * 0.27, g - u * 1.13, u * 1.5, 0.55 * bl);
                gl(R + u * 0.99, g - u * 1.13, u * 1.3, 0.5 * b2);
                group(R + u * 0.62, g, u, 1, () => {
                    rimColor = `rgba(90,150,255,${0.35 + 0.4 * bl})`;
                    const p = new Path2D();
                    p.moveTo(-1.0, 0.14);
                    p.lineTo(-1.0, 0.46);
                    p.quadraticCurveTo(-0.98, 0.56, -0.84, 0.58);
                    p.lineTo(-0.64, 0.94);
                    p.quadraticCurveTo(-0.6, 1.04, -0.48, 1.05);
                    p.lineTo(1.3, 1.05);
                    p.lineTo(1.3, 0.14);
                    p.closePath();
                    fill(p);
                    c.fillStyle = 'rgba(150,190,240,.22)';
                    c.beginPath();
                    c.moveTo(-0.74, 0.6);
                    c.lineTo(-0.57, 0.92);
                    c.lineTo(-0.3, 0.92);
                    c.lineTo(-0.3, 0.6);
                    c.fill();
                    c.fillStyle = 'rgba(255,214,150,.50)';
                    c.fillRect(0.25, 0.62, 0.5, 0.27);
                    c.fillStyle = 'rgba(230,240,255,.30)';
                    c.fillRect(-0.95, 0.4, 2.3, 0.05);
                    c.fillStyle = '#04060c';
                    for (const x of [-0.62, 0.85]) {
                        c.beginPath();
                        c.arc(x, 0.13, 0.145, 0, 7);
                        c.fill();
                    }
                    c.fillStyle = 'rgba(170,200,240,.3)';
                    for (const x of [-0.62, 0.85]) {
                        c.beginPath();
                        c.arc(x, 0.13, 0.06, 0, 7);
                        c.fill();
                    }
                    c.fillStyle = `rgba(150,205,255,${0.35 + 0.65 * bl})`;
                    c.fillRect(-0.42, 1.05, 0.2, 0.07);
                    c.fillStyle = `rgba(150,205,255,${0.35 + 0.65 * b2})`;
                    c.fillRect(0.26, 1.05, 0.2, 0.07);
                    c.fillStyle = 'rgba(255,246,214,.9)';
                    c.fillRect(-1.01, 0.33, 0.04, 0.07);
                });
                rimColor = `rgba(${(110 + 40 * bl) | 0},${(170 + 30 * bl) | 0},255,${0.6 + 0.4 * bl})`;
                // bicycle paramedic: rides in, brakes, puts a foot down
                {
                    const t0 = ph ? 1.5 : -0.3,
                        du = ph ? 3.1 : 3.9,
                        k = max(0, min(1, (l - t0) / du)),
                        far = ph ? 2.6 : 2.75,
                        rem = far * Math.pow(1 - k, 2.1),
                        e = ((x) => x * x * (3 - 2 * x))(max(0, min(1, (l - t0 - du * 0.84) / 0.7)));
                    group(R - u * (ph ? 0.52 : 0.66) + u * rem, g + u * 0.03, u, -1, () => {
                        const r0 = 0.195,
                            A = [-0.29, 0.2],
                            B = [0.32, 0.2],
                            C = [-0.02, 0.17],
                            a = PI + 0.45 + rem / (r0 * 1.45),
                            P = (x) => [C[0] + 0.095 * cos(x), C[1] + 0.095 * sin(x)],
                            ln = (q0, w, col) => {
                                c.save();
                                c.translate(light[0] * SG * 0.7, light[1] * 0.7);
                                line(q0, w, rimColor);
                                c.restore();
                                line(q0, w, col);
                            };
                        const lg = c.createLinearGradient(0.36, 0, 1.25, 0);
                        lg.addColorStop(0, 'rgba(235,244,255,.42)');
                        lg.addColorStop(1, 'rgba(235,244,255,0)');
                        c.fillStyle = lg;
                        c.beginPath();
                        c.moveTo(0.37, 0.49);
                        c.lineTo(1.25, 0.34);
                        c.lineTo(1.25, 0.0);
                        c.lineTo(0.37, 0.46);
                        c.fill();
                        for (const o of [A, B]) {
                            const w = rem / r0;
                            for (let i = 0; i < 7; i++) {
                                const z = w + (i * PI) / 3.5;
                                line(
                                    [
                                        [o[0], o[1]],
                                        [o[0] + cos(z) * 0.18, o[1] + sin(z) * 0.18],
                                    ],
                                    0.0035,
                                    'rgba(150,185,235,.38)',
                                );
                            }
                            c.beginPath();
                            c.arc(o[0] + light[0] * SG * 0.7, o[1] + light[1] * 0.7, r0 - 0.011, 0, 7);
                            c.lineWidth = 0.022;
                            c.strokeStyle = rimColor;
                            c.stroke();
                            c.beginPath();
                            c.arc(o[0], o[1], r0 - 0.011, 0, 7);
                            c.strokeStyle = bodyColor;
                            c.stroke();
                            c.beginPath();
                            c.arc(o[0], o[1], 0.016, 0, 7);
                            c.fillStyle = bodyColor;
                            c.fill();
                        }
                        const a2 = a + PI,
                            f2 = P(a2);
                        line([C, f2], 0.015);
                        line(
                            [
                                [f2[0] - 0.03, f2[1]],
                                [f2[0] + 0.03, f2[1]],
                            ],
                            0.014,
                        );
                        for (const q0 of [
                            [A, C],
                            [A, [-0.115, 0.47]],
                            [C, [-0.125, 0.515]],
                            [
                                [-0.115, 0.46],
                                [0.225, 0.475],
                            ],
                            [C, [0.245, 0.42]],
                            [[0.205, 0.56], [0.25, 0.4], B],
                        ])
                            ln(q0, 0.02);
                        ln(
                            [
                                [0.205, 0.56],
                                [0.265, 0.585],
                                [0.285, 0.565],
                            ],
                            0.016,
                        );
                        const sd = new Path2D();
                        limb(sd, [-0.19, 0.535], [-0.06, 0.527], 0.016, 0.011);
                        fill(sd);
                        line(
                            [
                                [-0.11, 0.44],
                                [-0.42, 0.44],
                            ],
                            0.014,
                        );
                        const bag = new Path2D();
                        bag.rect(-0.47, 0.2, 0.25, 0.235);
                        bag.rect(-0.45, 0.445, 0.24, 0.12);
                        fill(bag);
                        c.fillStyle = 'rgba(235,243,255,.8)';
                        c.fillRect(-0.362, 0.265, 0.034, 0.11);
                        c.fillRect(-0.4, 0.303, 0.11, 0.034);
                        c.fillStyle = 'rgba(255,70,60,.9)';
                        c.fillRect(-0.482, 0.47, 0.014, 0.035);
                        c.fillStyle = 'rgba(245,250,255,.95)';
                        c.beginPath();
                        c.arc(0.355, 0.475, 0.018, 0, 7);
                        c.fill();
                        const f1 = P(a),
                            an = (x) => [x[0] - 0.028, x[1] + 0.038],
                            g1 = [0.015, 0.03],
                            n1 = an(f1),
                            b = 0.006 * sin(T * 2.2) * e,
                            hp = [mix(-0.115, 0.035, e), mix(0.59, 0.522, e)],
                            nk = [mix(0.045, 0.095, e), mix(0.868, 0.836, e) + b];
                        person({
                            fem: 1,
                            hair: 2,
                            hip: hp,
                            neck: nk,
                            h1: [0.262, 0.6],
                            h2: [0.262, 0.6],
                            f1: [mix(n1[0], g1[0], e), mix(n1[1], g1[1], e) + 0.05 * sin(e * PI)],
                            f2: an(f2),
                            t1: -0.12 * (1 - e),
                            t2: -0.12,
                            look: mix(1.38, 1.55, e),
                            helmet: 2,
                            pack: 1,
                            ref: 'rgba(215,230,255,.7)',
                        });
                        line([C, f1], 0.015, '#0d1526');
                        line(
                            [
                                [f1[0] - 0.03, f1[1]],
                                [f1[0] + 0.03, f1[1]],
                            ],
                            0.014,
                        );
                    });
                }
                group(L, g + u * 0.05, u, 1, () => {
                    const d = 0.5 + 0.5 * sin(T * 11.3),
                        y = 0.035 * d;
                    const p = new Path2D();
                    limb(p, [-0.62, 0.055], [-0.18, 0.065], 0.045, 0.06);
                    limb(p, [-0.18, 0.07], [0.24, 0.085 - y * 0.25], 0.072, 0.088);
                    p.moveTo(0.43, 0.085);
                    p.ellipse(0.37, 0.085, 0.066, 0.06, 0, 0, 7);
                    limb(p, [-0.62, 0.05], [-0.66, 0.13], 0.025, 0.02);
                    limb(p, [0.1, 0.05], [-0.12, 0.03], 0.03, 0.025);
                    fill(p);
                    person({
                        fem: 1,
                        hair: 3,
                        hip: [-0.21, 0.285],
                        neck: [0.045, 0.505 - y * 0.6],
                        h1: [0.11, 0.185 - y],
                        h2: [0.1, 0.185 - y],
                        f1: [-0.44, 0.055],
                        f2: [-0.48, 0.055],
                        t1: 3.3,
                        t2: 3.3,
                        look: 1.05,
                        ref: 'rgba(215,230,255,.65)',
                    });
                    person({
                        hair: 1,
                        beard: 1,
                        face: -1,
                        hip: [0.86, 0.27],
                        neck: [0.67, 0.515],
                        h1: [0.455, 0.225],
                        h2: [0.47, 0.195],
                        f1: [1.05, 0.055],
                        f2: [1.09, 0.055],
                        t1: -0.15,
                        t2: -0.15,
                        look: 2.05,
                        pack: 1,
                        ref: 'rgba(215,230,255,.65)',
                    });
                    polygon([
                        [-1.1, 0.0],
                        [-1.1, 0.24],
                        [-1.04, 0.28],
                        [-0.84, 0.28],
                        [-0.78, 0.24],
                        [-0.78, 0.0],
                    ]);
                    line(
                        [
                            [-1.0, 0.28],
                            [-0.98, 0.34],
                            [-0.9, 0.34],
                            [-0.88, 0.28],
                        ],
                        0.016,
                    );
                    c.fillStyle = 'rgba(235,243,255,.75)';
                    c.fillRect(-0.965, 0.09, 0.05, 0.13);
                    c.fillRect(-1.005, 0.13, 0.13, 0.05);
                });
            },
            // 4 flood, sandbags: a chain passes bags on, two people build the wall standing on firm ground
            (W, H, u, g, L, R, ph, l) => {
                if (!ph) L += u * 0.18;
                R -= u * (ph ? 0.43 : 0.5);
                rimColor = 'rgba(190,215,225,.65)';
                bodyColor = '#0a1216';
                light = [0.01, 0.013];
                wave(W, g - u * 0.1, H, u * 0.012, 0.9, 'rgba(52,74,80,.75)', 'rgba(200,225,230,.25)');
                ground(W, H, (x) => g + u * 0.01 * sin(x * 0.02), '#0a1216');
                const bag = (x, y, r, al) => {
                    if (al === 0) return;
                    c.save();
                    if (al) c.globalAlpha *= al;
                    const p = new Path2D();
                    p.ellipse(x, y, 0.125, 0.058, r || 0, 0, 7);
                    fill(p);
                    c.strokeStyle = 'rgba(190,215,225,.22)';
                    c.lineWidth = 0.008;
                    c.beginPath();
                    c.moveTo(x + 0.07, y - 0.04);
                    c.lineTo(x + 0.07, y + 0.045);
                    c.stroke();
                    c.restore();
                };
                const per = 2.4,
                    t = (T % per) / per,
                    E = (k) => (k < 0 ? 0 : k > 1 ? 1 : k * k * (3 - 2 * k));
                // first half: persons 1 and 3 carry to the right, second half: person 2; the way back is always with empty hands
                group(L - u * 0.05, g + u * 0.02, u, 1, () => {
                    const X = [-0.66, -0.16, 0.34],
                        sw = E(t * 2) - E(t * 2 - 1),
                        a1 = t < 0.5,
                        h = (i, s) => [
                            X[i] + mix(i ? -0.24 : -0.2, i == 2 ? 0.2 : 0.24, s),
                            0.545 + 0.03 * sin(s * PI) - 0.035 * (i == 0 ? 1 - s : i == 2 ? s : 0),
                        ];
                    for (const x of [-0.86, 0.54])
                        for (let r = 0; r < 5; r++) bag(x + 0.018 * sin(r * 2.4 + x), 0.055 + r * 0.098, 0.04 * sin(r * 3));
                    bag(-0.86, 0.545, 0, a1 ? 0 : E((t - 0.55) * 3) || 0);
                    bag(0.54, 0.545, 0, a1 ? 0 : 1 - E((t - 0.6) * 2.6));
                    X.forEach((x, i) => {
                        const s = i % 2 ? 1 - sw : sw,
                            a = h(i, s),
                            w = mix(-0.05, 0.05, s),
                            e = mix(0.95, -0.95, s);
                        person({
                            front: 0.085,
                            hip: [x + w * 0.3, 0.522],
                            neck: [x + w, 0.83],
                            h1: [a[0] + 0.06, a[1] - 0.03],
                            h2: [a[0] - 0.06, a[1] - 0.03],
                            e1: e,
                            e2: e,
                            f1: [x + 0.105, 0.035],
                            f2: [x - 0.105, 0.035],
                            k1: 0.8,
                            k2: -0.8,
                            t1: -0.25,
                            t2: PI + 0.25,
                            look: 1.57 - w * 3,
                            helmet: i != 1,
                            fem: i == 0,
                            hair: [4, 1, 0][i],
                            wide: i == 1 ? 0.012 : 0,
                            ref: 'rgba(235,245,225,.6)',
                        });
                        if (a1 == (i != 1)) bag(a[0], a[1] + 0.035);
                    });
                });
                group(R, g + u * 0.02, u, 1, () => {
                    const s = E((l - (ph ? 3.3 : 1.3)) / 1.7),
                        tp = 0.012 * max(0, sin(T * 4)) * s,
                        t2 = 0.014 * max(0, sin(T * 3.4 + 1));
                    for (let r = 0; r < 5; r++)
                        for (let i = r == 4 ? 1 : 0; i < 4 - (r % 2); i++)
                            bag(0.11 + (r % 2) * 0.107 + i * 0.215, 0.055 + r * 0.098, 0.05 * sin(i * 3 + r));
                    const B = [mix(-0.01, 0.11, s), mix(0.6, 0.447, s) + 0.05 * sin(s * PI)];
                    bag(B[0], B[1], 0.06 * (1 - s));
                    person({
                        wide: 0.012,
                        hip: [mix(-0.28, -0.22, s), 0.488],
                        neck: [mix(-0.235, -0.09, s), mix(0.8, 0.775, s)],
                        h1: [B[0] + mix(-0.02, -0.03, s), B[1] + mix(-0.045, 0.055, s) + tp],
                        h2: [B[0] + mix(-0.07, -0.08, s), B[1] + mix(-0.03, 0.045, s) + tp],
                        f1: [-0.17, 0.035],
                        f2: [-0.42, 0.035],
                        look: mix(1.45, 1.15, s),
                        helmet: 1,
                        ref: 'rgba(235,245,225,.6)',
                    });
                    person({
                        fem: 1,
                        hair: 2,
                        face: -1,
                        hip: [1.13, 0.488],
                        neck: [0.985, 0.768],
                        h1: [0.755, 0.515 + t2],
                        h2: [0.805, 0.51 + t2],
                        f1: [1.0, 0.035],
                        f2: [1.3, 0.035],
                        look: 1.98,
                        helmet: 1,
                        ref: 'rgba(235,245,225,.6)',
                    });
                });
            },
            // 5 psychosocial care: sitting beside somebody; talking to a child
            (W, H, u, g, L, R, ph) => {
                rimColor = 'rgba(255,196,140,.85)';
                bodyColor = '#0b1020';
                light = [0.01, 0.012];
                ground(W, H, () => g, '#0b1020');
                const br = 0.006 * sin(T * 1.3);
                group(L, g + u * 0.02, u * 1.08, 1, () => {
                    const back = (x, y, sw, lean, hd, hair, blanket) => {
                        const N = [x + lean, y + 0.335],
                            p = new Path2D();
                        for (const k of [-1, 1]) {
                            limb(p, [x + k * 0.07, y - 0.02], [x + k * 0.075, 0.05], 0.046, 0.028);
                            limb(p, [x + k * 0.075, 0.03], [x + k * 0.095, 0.022], 0.027, 0.022);
                        }
                        limb(p, [x, y + 0.02], [x + lean * 0.5, y + 0.17], 0.092, 0.084);
                        limb(p, [x + lean * 0.5, y + 0.17], [N[0], N[1] - 0.085], 0.084, 0.088);
                        limb(p, [N[0] - sw, N[1] - 0.055], [N[0] + sw, N[1] - 0.055], 0.044, 0.044);
                        limb(p, [N[0], N[1] - 0.03], [N[0] + hd * 0.5, N[1] + 0.05], 0.036, 0.034);
                        const C = [N[0] + hd, N[1] + 0.085];
                        p.moveTo(C[0] + 0.056, C[1]);
                        p.ellipse(C[0], C[1], 0.056, 0.069, -hd * 2, 0, 7);
                        if (hair) {
                            p.moveTo(C[0] + 0.064, C[1] + 0.008);
                            p.ellipse(C[0], C[1] + 0.008, 0.064, 0.068, -hd * 2, 0, 7);
                            limb(p, [C[0], C[1]], [C[0] - hd * 0.3, C[1] - 0.1], 0.06, 0.045);
                        }
                        return { N, p };
                    };
                    const A = back(-0.17, 0.3, 0.108, 0.02, 0.035, 0),
                        B = back(0.17, 0.3, 0.09, -0.005, -0.018, 1);
                    const arm = (p, a, b, d) => {
                        limb(p, a, b, 0.042, 0.034);
                        limb(p, b, d, 0.034, 0.024);
                    };
                    arm(A.p, [A.N[0] - 0.095, A.N[1] - 0.06], [-0.3, 0.415], [-0.24, 0.3]);
                    fill(A.p);
                    // rescue blanket round the shoulders
                    const n = A.N,
                        b = new Path2D();
                    b.moveTo(n[0] - 0.045, n[1] - 0.005);
                    b.bezierCurveTo(n[0] - 0.14, n[1] - 0.02, -0.33, 0.5, -0.335, 0.27);
                    b.quadraticCurveTo(-0.17, 0.235, -0.025, 0.27);
                    b.bezierCurveTo(-0.01, 0.5, n[0] + 0.14, n[1] - 0.02, n[0] + 0.045, n[1] - 0.005);
                    b.quadraticCurveTo(n[0], n[1] - 0.03, n[0] - 0.045, n[1] - 0.005);
                    b.closePath();
                    fill(b, '#4a371f');
                    for (const k of [-0.27, -0.21, -0.15, -0.085])
                        line(
                            [
                                [n[0] + (k + 0.17) * 0.45, n[1] - 0.05],
                                [k + 0.008 * sin(k * 40), 0.42],
                                [k * 1.06 + 0.012, 0.28],
                            ],
                            0.007,
                            'rgba(255,205,130,.34)',
                        );
                    arm(B.p, [B.N[0] + 0.105, B.N[1] - 0.06], [0.305, 0.415], [0.25, 0.3]);
                    fill(B.p);
                    c.strokeStyle = 'rgba(255,228,190,.6)';
                    c.lineWidth = 0.016;
                    c.lineCap = 'butt';
                    for (const y of [0.4, 0.5]) {
                        c.beginPath();
                        c.moveTo(0.085, y);
                        c.lineTo(0.255, y);
                        c.stroke();
                    }
                    const h = new Path2D();
                    arm(h, [B.N[0] - 0.095, B.N[1] - 0.055], [-0.045, 0.515 + br], [-0.215, 0.555 + br]);
                    h.moveTo(-0.195, 0.555 + br);
                    h.ellipse(-0.222, 0.558 + br, 0.03, 0.024, 0.2, 0, 7);
                    fill(h);
                    for (const y of [0.275, 0.365, 0.455]) {
                        const p = new Path2D();
                        limb(p, [-0.56, y], [0.56, y], y < 0.3 ? 0.022 : 0.017, y < 0.3 ? 0.022 : 0.017);
                        fill(p);
                    }
                    for (const x of [-0.5, 0.5]) {
                        const p = new Path2D();
                        limb(p, [x, 0.47], [x, 0.02], 0.018, 0.018);
                        fill(p);
                    }
                });
                group(R + (ph ? 0 : u * 0.05), g + u * 0.02, u, 1, () => {
                    const k = 0.012 * sin(T * 1.1),
                        M = [0.205, 0.455 + k];
                    person({
                        fem: 1,
                        face: -1,
                        hip: [0.8, 0.526],
                        neck: [0.77, 0.835],
                        h1: [0.525, 0.56],
                        h2: [0.79, 0.5],
                        f1: [0.76, 0.035],
                        f2: [0.86, 0.035],
                        look: 1.85,
                        hair: 4,
                    });
                    person({
                        wide: 0.008,
                        hip: [-0.24, 0.3],
                        neck: [-0.13, 0.59],
                        h1: [M[0] - 0.035, M[1] + 0.01],
                        h2: [0.0, 0.34],
                        f1: [0.03, 0.035],
                        f2: [-0.52, 0.06],
                        t2: 3.7,
                        look: 1.45,
                        vest: 1,
                        hair: 1,
                        ref: 'rgba(255,228,190,.6)',
                    });
                    at(0.44, 0, 0.62, () =>
                        person({
                            face: -1,
                            hs: 1.28,
                            hip: [0, 0.525],
                            neck: [-0.015, 0.825],
                            h1: [(M[0] + 0.03 - 0.44) / 0.62, (M[1] - 0.005) / 0.62],
                            h2: [(M[0] + 0.05 - 0.44) / 0.62, (M[1] - 0.05) / 0.62],
                            f1: [-0.05, 0.04],
                            f2: [0.06, 0.04],
                            look: 1.68,
                            hair: 1,
                        }),
                    );
                    // teddy
                    const t = new Path2D(),
                        X = M[0],
                        Y = M[1];
                    for (const [a, b, r] of [
                        [0, 0, 0.04],
                        [0, 0.058, 0.031],
                        [-0.024, 0.085, 0.012],
                        [0.024, 0.085, 0.012],
                        [-0.038, 0.012, 0.014],
                        [0.038, 0.012, 0.014],
                        [-0.022, -0.042, 0.017],
                        [0.022, -0.042, 0.017],
                    ]) {
                        t.moveTo(X + a + r, Y + b);
                        t.arc(X + a, Y + b, r, 0, 7);
                    }
                    fill(t, '#4b301d');
                });
            },
            // 6 youth work: camp fire, high five
            (W, H, u, g, L, R, ph) => {
                if (!ph) {
                    L += u * 0.16;
                    R -= u * 0.1;
                }
                const fl = 0.85 + 0.15 * sin(T * 7.1) * sin(T * 4.3);
                rimColor = `rgba(255,160,70,${0.75 + 0.2 * fl})`;
                bodyColor = '#0a0c16';
                light = [0.012, 0.008];
                ground(W, H, (x) => g + u * 0.008 * sin(x * 0.03), '#0a0c16');
                const fx = L + u * 0.1,
                    glow = (x, y, r, a) => {
                        const k = c.createRadialGradient(x, y, 0, x, y, r);
                        k.addColorStop(0, `rgba(255,170,70,${a})`);
                        k.addColorStop(0.35, `rgba(255,110,30,${a * 0.35})`);
                        k.addColorStop(1, 'rgba(255,80,10,0)');
                        c.globalCompositeOperation = 'screen';
                        c.fillStyle = k;
                        c.fillRect(x - r, y - r, 2 * r, 2 * r);
                        c.globalCompositeOperation = 'source-over';
                    };
                glow(fx, g - u * 0.2, u * 2.1, 0.55 * fl);
                group(L, g + u * 0.02, u, 1, () => {
                    const F = 0.1;
                    for (const [a, b] of [
                        [
                            [-0.16, 0.025],
                            [0.16, 0.055],
                        ],
                        [
                            [-0.15, 0.06],
                            [0.15, 0.025],
                        ],
                    ]) {
                        const p = new Path2D();
                        limb(p, [F + a[0], a[1]], [F + b[0], b[1]], 0.024, 0.022);
                        fill(p);
                    }
                    for (const [w, h, col, o] of [
                        [0.15, 0.4, 'rgba(255,90,20,.75)', 0],
                        [0.105, 0.3, 'rgba(255,160,40,.9)', 1.7],
                        [0.055, 0.19, 'rgba(255,236,160,.95)', 3.1],
                    ]) {
                        const a = 0.035 * sin(T * 5 + o),
                            b = 0.025 * sin(T * 7.3 + o * 2),
                            t = h * (0.9 + 0.1 * sin(T * 9 + o));
                        c.fillStyle = col;
                        c.beginPath();
                        c.moveTo(F - w, 0.05);
                        c.bezierCurveTo(F - w * 1.15, 0.05 + t * 0.45, F - w * 0.1 + b, t * 0.55, F + a, 0.05 + t);
                        c.bezierCurveTo(F + w * 0.25 + b, t * 0.62, F + w * 1.15, 0.05 + t * 0.4, F + w, 0.05);
                        c.closePath();
                        c.fill();
                    }
                    for (let i = 0; i < 14; i++) {
                        const k = (T * 0.35 + i * 0.37) % 1;
                        c.fillStyle = `rgba(255,180,80,${0.8 * (1 - k)})`;
                        c.fillRect(F + 0.1 * sin(i * 5 + T * 1.5) * (0.3 + k), 0.3 + k * 1.0, 0.01, 0.01);
                    }
                    const log = (a, b) => {
                        const p = new Path2D();
                        limb(p, [a, 0.11], [b, 0.11], 0.085, 0.085);
                        fill(p);
                    };
                    log(-1.18, -0.34);
                    log(0.52, 0.96);
                    // guitar player
                    const st = 0.035 * sin(T * 6.5);
                    const P = { hip: [-0.98, 0.27], neck: [-0.95, 0.58], f1: [-0.6, 0.04], f2: [-0.66, 0.04], look: 1.32, hair: 4, fem: 1 };
                    const G = [-0.8, 0.385];
                    person({ ...P, h1: [-0.79 + st * 0.3, 0.4 + st], h2: [-0.6, 0.525] });
                    const p = new Path2D();
                    p.moveTo(G[0] + 0.085, G[1] - 0.005);
                    p.ellipse(G[0] - 0.02, G[1] - 0.012, 0.1, 0.088, 0.3, 0, 7);
                    p.moveTo(G[0] + 0.13, G[1] + 0.03);
                    p.ellipse(G[0] + 0.07, G[1] + 0.03, 0.07, 0.064, 0.3, 0, 7);
                    fill(p, '#3a2012');
                    line(
                        [
                            [G[0] + 0.1, G[1] + 0.045],
                            [G[0] + 0.33, G[1] + 0.175],
                        ],
                        0.022,
                    );
                    line(
                        [
                            [G[0] + 0.33, G[1] + 0.175],
                            [G[0] + 0.375, G[1] + 0.2],
                        ],
                        0.036,
                    );
                    c.fillStyle = '#120a06';
                    c.beginPath();
                    c.arc(G[0] + 0.055, G[1] + 0.025, 0.024, 0, 7);
                    c.fill();
                    {
                        const q0 = new Path2D(),
                            S = [-0.954, 0.54],
                            [n, e] = bend(S, [-0.79 + st * 0.3, 0.4 + st], ARM[0], ARM[1], -1);
                        limb(q0, S, n, 0.043, 0.033);
                        limb(q0, n, e, 0.034, 0.023);
                        q0.moveTo(e[0] + 0.027, e[1]);
                        q0.arc(e[0], e[1], 0.027, 0, 7);
                        fill(q0);
                    }
                    at(-0.37, 0, 0.72, () =>
                        person({
                            hs: 1.24,
                            hip: [0, 0.345],
                            neck: [0.07, 0.64],
                            h1: [0.31, 0.47],
                            h2: [0.29, 0.44],
                            f1: [0.3, 0.045],
                            f2: [0.24, 0.045],
                            look: 1.35,
                            hair: 2,
                        }),
                    );
                    const d = 0.01 * sin(T * 1.4);
                    line(
                        [
                            [-0.19, 0.315],
                            [F - 0.07, 0.385 + d],
                        ],
                        0.011,
                    );
                    line(
                        [
                            [F - 0.075, 0.384 + d],
                            [F - 0.035, 0.39 + d],
                        ],
                        0.034,
                        '#f0dcc0',
                    );
                    at(0.72, 0, 0.72, () =>
                        person({
                            face: -1,
                            hs: 1.24,
                            hip: [0, 0.345],
                            neck: [-0.05, 0.645],
                            h1: [-0.27, 0.5 + 0.03 * sin(T * 2)],
                            h2: [-0.2, 0.38],
                            f1: [-0.31, 0.045],
                            f2: [-0.25, 0.045],
                            look: 1.75,
                            hair: 1,
                        }),
                    );
                });
                group(R, g + u * 0.02, u, 1, () => {
                    const t = new Path2D();
                    t.moveTo(0.45, 0);
                    t.lineTo(1.02, 0.98);
                    t.lineTo(1.62, 0);
                    t.closePath();
                    fill(t, '#141727');
                    c.fillStyle = 'rgba(255,186,96,.30)';
                    c.beginPath();
                    c.moveTo(0.86, 0);
                    c.lineTo(1.02, 0.8);
                    c.lineTo(1.18, 0);
                    c.closePath();
                    c.fill();
                    line(
                        [
                            [1.02, 0.98],
                            [0.14, 0.0],
                        ],
                        0.006,
                        'rgba(255,190,120,.3)',
                    );
                    line(
                        [
                            [1.02, 0.94],
                            [1.02, 1.34],
                        ],
                        0.014,
                    );
                    const f = [[1.02, 1.34]];
                    for (let i = 1; i <= 6; i++) f.push([1.02 - i * 0.05, 1.3 - i * 0.006 + 0.014 * sin(T * 4 - i)]);
                    f.push([1.02, 1.17]);
                    polygon(f, '#7d2a18');
                    const pe = 2.6,
                        x = (T % pe) / pe,
                        E = (k) => (k < 0 ? 0 : k > 1 ? 1 : k * k * (3 - 2 * k)),
                        a = E(x * 4) - E(x * 2.6 - 1.1),
                        h = [mix(-0.2, -0.055, a), mix(0.52, 0.745, a)];
                    person({
                        beard: 1,
                        wide: 0.006,
                        hip: [-0.4, 0.522],
                        neck: [mix(-0.38, -0.34, a), 0.825],
                        h1: h,
                        h2: [-0.39, 0.49],
                        f1: [-0.32, 0.035],
                        f2: [-0.46, 0.035],
                        look: 1.42,
                        hair: 1,
                        vest: 1,
                        ref: 'rgba(255,214,150,.5)',
                    });
                    at(0.17, 0, 0.72, () =>
                        person({
                            face: -1,
                            hs: 1.24,
                            hip: [0.02, 0.525],
                            neck: [mix(0.02, -0.02, a), 0.83],
                            h1: [mix(-0.18, -0.262, a), mix(0.55, 1.01, a)],
                            h2: [0.05, 0.48],
                            f1: [-0.03, 0.04],
                            f2: [0.07, 0.04],
                            look: 1.72,
                            hair: 5,
                        }),
                    );
                    const j = 0.13 * Math.pow(max(0, sin(T * 3.2)), 0.8),
                        z = 1 - min(1, j * 14);
                    at(0.56, j, 0.7, () =>
                        person({
                            front: 0.08,
                            hs: 1.24,
                            hip: [0, 0.525 - 0.03 * z],
                            neck: [0, 0.835 - 0.03 * z],
                            h1: [0.2, 1.06 - 0.05 * z],
                            h2: [-0.2, 1.06 - 0.05 * z],
                            e1: -0.9,
                            e2: 0.9,
                            f1: [0.085, 0.035 - 0.02 * (1 - z)],
                            f2: [-0.085, 0.035 - 0.02 * (1 - z)],
                            k1: 0.9,
                            k2: -0.9,
                            t1: -0.3 - 0.5 * (1 - z),
                            t2: PI + 0.3 + 0.5 * (1 - z),
                            hair: 1,
                        }),
                    );
                });
            },
            // 7 fawn rescue with a drone
            (W, H, u, g, L, R, ph) => {
                rimColor = 'rgba(255,214,150,.9)';
                bodyColor = '#0f1a14';
                light = [0.01, 0.012];
                const grass = (y, hh, n, col, sd) => {
                    c.beginPath();
                    for (let i = 0; i < n; i++) {
                        const r = abs(sin(i * 12.9898 + sd) * 43758.5) % 1,
                            x = ((i + r) / n) * W,
                            h = hh * (0.55 + 0.75 * (abs(sin(i * 78.2 + sd) * 9631.7) % 1)),
                            w = (sin(T * 1.1 + x * 0.012) * 0.16 + sin(T * 2.3 + i) * 0.05 + (r - 0.5) * 0.5) * h;
                        c.moveTo(x - hh * 0.045, y + 4);
                        c.quadraticCurveTo(x + w * 0.25, y - h * 0.6, x + w, y - h);
                        c.quadraticCurveTo(x + w * 0.35, y - h * 0.55, x + hh * 0.045, y + 4);
                        c.closePath();
                    }
                    c.fillStyle = col;
                    c.fill();
                };
                const n = Math.ceil(W / (u * 0.034));
                grass(g - u * 0.03, u * 0.22, n, '#33452c', 1);
                ground(W, H, (x) => g - u * 0.02 + u * 0.01 * sin(x * 0.02), '#0f1a14');
                const dx = 0.1 + 0.1 * sin(T * 0.45),
                    dy = (ph ? 1.06 : 1.52) + 0.03 * sin(T * 1.3);
                group(R, g + u * 0.02, u, 1, () => {
                    const k = c.createLinearGradient(0, dy, 0, 0.05);
                    k.addColorStop(0, 'rgba(150,235,255,.34)');
                    k.addColorStop(1, 'rgba(150,235,255,.03)');
                    c.fillStyle = k;
                    c.beginPath();
                    c.moveTo(dx - 0.02, dy - 0.06);
                    c.lineTo(0.02 + 0.16, 0.04);
                    c.lineTo(0.02 + 0.62, 0.04);
                    c.lineTo(dx + 0.02, dy - 0.06);
                    c.fill();
                    const p = new Path2D();
                    limb(p, [dx - 0.075, dy], [dx + 0.075, dy], 0.03, 0.03);
                    limb(p, [dx - 0.06, dy + 0.01], [dx - 0.2, dy + 0.045], 0.011, 0.009);
                    limb(p, [dx + 0.06, dy + 0.01], [dx + 0.2, dy + 0.045], 0.011, 0.009);
                    for (const q0 of [-1, 1]) {
                        limb(p, [dx + q0 * 0.2, dy + 0.035], [dx + q0 * 0.2, dy + 0.07], 0.014, 0.012);
                        limb(p, [dx + q0 * 0.055, dy - 0.02], [dx + q0 * 0.085, dy - 0.085], 0.007, 0.007);
                    }
                    p.moveTo(dx + 0.024, dy - 0.045);
                    p.arc(dx, dy - 0.045, 0.024, 0, 7);
                    fill(p);
                    for (const q0 of [-1, 1]) {
                        c.fillStyle = `rgba(235,240,230,${0.35 + 0.1 * sin(T * 31)})`;
                        c.beginPath();
                        c.ellipse(dx + q0 * 0.2, dy + 0.082, 0.135, 0.01, 0, 0, 7);
                        c.fill();
                    }
                    c.fillStyle = `rgba(255,70,50,${sin(T * 4) > 0 ? 0.95 : 0.25})`;
                    c.beginPath();
                    c.arc(dx - 0.07, dy - 0.005, 0.01, 0, 7);
                    c.fill();
                    // crate
                    const cr = new Path2D();
                    cr.rect(0.8, 0.0, 0.46, 0.27);
                    c.fillStyle = '#1b2a1e';
                    c.save();
                    c.translate(0.01, 0.012);
                    c.fillStyle = rimColor;
                    c.fill(cr);
                    c.restore();
                    c.fillStyle = '#22301f';
                    c.fill(cr);
                    for (const y of [0.07, 0.14, 0.21])
                        line(
                            [
                                [0.83, y],
                                [1.23, y],
                            ],
                            0.012,
                            'rgba(10,18,12,.8)',
                        );
                    const b = 0.008 * sin(T * 1.6),
                        m = 0.02 * sin(T * 0.9);
                    person({
                        fem: 1,
                        hip: [-0.2, 0.28],
                        neck: [0.0, 0.523],
                        h1: [0.218 + m, 0.245],
                        h2: [0.2 + m, 0.215],
                        f1: [-0.4, 0.055],
                        f2: [-0.45, 0.055],
                        t1: 3.35,
                        t2: 3.35,
                        look: 1.05,
                        helmet: 0,
                        hair: 3,
                        vest: 1,
                        ref: 'rgba(255,232,190,.55)',
                    });
                    // fawn, lying with folded legs
                    const X = 0.4,
                        f = new Path2D(),
                        e = 0.02 * sin(T * 2.1) * (sin(T * 0.8) > 0.3 ? 1 : 0);
                    f.moveTo(X + 0.145, 0.115 + b * 0.5);
                    f.ellipse(X, 0.115 + b * 0.5, 0.145, 0.07 + b * 0.5, -0.06, 0, 7);
                    f.moveTo(X - 0.03, 0.115);
                    f.ellipse(X - 0.095, 0.12, 0.075, 0.075, 0, 0, 7);
                    limb(f, [X + 0.1, 0.135], [X + 0.165, 0.245], 0.05, 0.03);
                    const Hx = X + 0.185,
                        Hy = 0.268;
                    f.moveTo(Hx + 0.046, Hy);
                    f.ellipse(Hx, Hy, 0.046, 0.036, 0, 0, 7);
                    limb(f, [Hx + 0.015, Hy - 0.004], [Hx + 0.078, Hy - 0.022], 0.026, 0.014);
                    f.moveTo(Hx - 0.01, Hy + 0.06);
                    f.ellipse(Hx - 0.028 - e * 0.3, Hy + 0.062, 0.017, 0.045, 0.42 + e * 6, 0, 7);
                    f.moveTo(Hx + 0.02, Hy + 0.06);
                    f.ellipse(Hx + 0.006, Hy + 0.066, 0.017, 0.045, 0.02 + e * 5, 0, 7);
                    limb(f, [X + 0.1, 0.085], [X + 0.185, 0.05], 0.026, 0.015);
                    limb(f, [X + 0.185, 0.05], [X + 0.09, 0.03], 0.015, 0.011);
                    limb(f, [X - 0.1, 0.085], [X - 0.02, 0.045], 0.036, 0.016);
                    limb(f, [X - 0.02, 0.045], [X - 0.13, 0.028], 0.015, 0.011);
                    fill(f, '#4a2b18');
                    c.fillStyle = 'rgba(255,232,196,.75)';
                    for (const [a, b2] of [
                        [-0.13, 0.155],
                        [-0.085, 0.165],
                        [-0.04, 0.162],
                        [0.005, 0.158],
                        [0.05, 0.15],
                        [-0.11, 0.125],
                        [-0.06, 0.13],
                        [-0.01, 0.126],
                        [0.04, 0.12],
                    ]) {
                        c.beginPath();
                        c.ellipse(X + a, b2, 0.0095, 0.0075, 0, 0, 7);
                        c.fill();
                    }
                    c.fillStyle = '#0b0705';
                    c.beginPath();
                    c.arc(Hx + 0.018, Hy + 0.006, 0.0065, 0, 7);
                    c.fill();
                    c.beginPath();
                    c.arc(Hx + 0.089, Hy - 0.022, 0.009, 0, 7);
                    c.fill();
                });
                group(L, g + u * 0.02, u, 1, () => {
                    const k = 0.01 * sin(T * 1.7);
                    person({
                        hip: [-0.62, 0.528],
                        neck: [-0.61, 0.838],
                        h1: [-0.535, 0.972],
                        h2: [-0.6, 0.5],
                        f1: [-0.57, 0.035],
                        f2: [-0.67, 0.035],
                        look: 1.72,
                        hair: 1,
                        wide: 0.01,
                        vest: 1,
                        ref: 'rgba(255,232,190,.55)',
                    });
                    person({
                        fem: 1,
                        hip: [0.1, 0.528],
                        neck: [0.12, 0.838],
                        h1: [0.335, 0.61 + k],
                        h2: [0.32, 0.595 + k],
                        f1: [0.155, 0.035],
                        f2: [0.05, 0.035],
                        look: 1.66,
                        helmet: 0,
                        hair: 2,
                        vest: 1,
                        ref: 'rgba(255,232,190,.55)',
                    });
                    const p = new Path2D();
                    limb(p, [0.335, 0.615 + k], [0.425, 0.635 + k], 0.022, 0.022);
                    limb(p, [0.41, 0.64 + k], [0.445, 0.735 + k], 0.006, 0.005);
                    fill(p);
                    c.fillStyle = 'rgba(150,235,255,.75)';
                    c.beginPath();
                    c.moveTo(0.35, 0.645 + k);
                    c.lineTo(0.415, 0.66 + k);
                    c.lineTo(0.4, 0.725 + k);
                    c.lineTo(0.335, 0.71 + k);
                    c.fill();
                });
                grass(g + u * 0.07, u * 0.17, n, '#14231a', 5);
                grass(g + u * 0.16, u * 0.2, n, '#0b1610', 9);
            },
        ];
        const pole = (a, b) => {
            const p = new Path2D();
            limb(p, a, b, 0.011, 0.011);
            fill(p);
        };
        const D = 6,
            F = 1,
            ORDER = [0, 1, 2, 3, 5, 4, 6, 7];
        return {
            seconds: D,
            order: ORDER,
            sceneAt(t) {
                const i = Math.floor(t / D) % ORDER.length,
                    l = t % D;
                return { k: ORDER[i], n: ORDER[(i + 1) % ORDER.length], x: max(0, (l - D + F) / F), l };
            },
            layout(W, H, l) {
                const ph = W < H * 0.9,
                    u = ph ? min(H * 0.17, W * 0.34) : min(H * 0.31, W * 0.148),
                    e = (x) => (x < 0 ? 0 : x > 1 ? 1 : x * x * (3 - 2 * x)),
                    cam = ph ? W * 1.05 * e((l - 2.1) / 1.6) : 0,
                    dr = (l - 3) * u * 0.012;
                return {
                    ph,
                    u,
                    g: H * (ph ? 0.855 : 0.87),
                    L: (ph ? W * 0.5 - cam : W * 0.165) + dr,
                    R: (ph ? W * 1.55 - cam : W * 0.85) + dr,
                };
            },
            draw(x, W, H, t) {
                c = x;
                T = t;
                const a = this.sceneAt(t);
                const one = (k, l, al) => {
                    const G = this.layout(W, H, l);
                    c.save();
                    c.globalAlpha = al;
                    S[k](W, H, G.u, G.g, G.L, G.R, G.ph, l);
                    c.restore();
                };
                if (a.x <= 0) {
                    one(a.k, a.l, 1);
                    return;
                }
                c.save();
                const e = a.x * a.x * (3 - 2 * a.x);
                if (!this.b) this.b = document.createElement('canvas');
                const b = this.b,
                    d = x.canvas;
                if (b.width != d.width || b.height != d.height) {
                    b.width = d.width;
                    b.height = d.height;
                }
                for (const [k, l, al] of [
                    [a.k, a.l, 1 - e],
                    [a.n, a.l - D, e],
                ]) {
                    c = b.getContext('2d');
                    c.setTransform(1, 0, 0, 1, 0, 0);
                    c.clearRect(0, 0, b.width, b.height);
                    c.setTransform(d.width / W, 0, 0, d.width / W, 0, 0);
                    one(k, l, 1);
                    x.save();
                    x.setTransform(1, 0, 0, 1, 0, 0);
                    x.globalAlpha = al;
                    x.drawImage(b, 0, 0);
                    x.restore();
                }
                c = x;
                c.restore();
            },
        };
    })();

    const isStill = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const FRAME_MS = 32;
    // only slow frames for that long: the device cannot keep up, e.g. without a graphics card
    const SLOW_FRAME_MS = 120;
    const MAX_SLOW_MS = 3000;

    function start() {
        const sky = addCanvas(),
            people = addCanvas(),
            ctx = people.getContext('2d');
        const gl = sky.getContext('webgl', { antialias: false });
        const programs = [];
        let now = isStill ? 2 : 0;
        let last = 0,
            slowTime = 0,
            isStopped = false;

        if (!gl) throw new Error('no WebGL');
        shuffle(figures.order);
        gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
        gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
        gl.enableVertexAttribArray(0);
        gl.vertexAttribPointer(0, 2, gl.FLOAT, false, 0, 0);
        gl.blendFunc(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA);

        // every visit shows the scenes in another order, each of them once before the first one returns
        function shuffle(list) {
            for (let i = list.length - 1; i > 0; i--) {
                const j = Math.floor(Math.random() * (i + 1));
                [list[i], list[j]] = [list[j], list[i]];
            }
        }

        function addCanvas() {
            const canvas = document.createElement('canvas');
            canvas.className = 'login-canvas';
            canvas.setAttribute('aria-hidden', 'true');
            document.body.append(canvas);
            return canvas;
        }

        function compile(type, source) {
            const shader = gl.createShader(type);
            gl.shaderSource(shader, source);
            gl.compileShader(shader);
            if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) throw new Error(gl.getShaderInfoLog(shader));
            return shader;
        }

        function programOf(scene) {
            if (programs[scene]) return programs[scene];
            const program = gl.createProgram();
            gl.attachShader(program, compile(gl.VERTEX_SHADER, 'attribute vec2 a;void main(){gl_Position=vec4(a,0,1);}'));
            gl.attachShader(program, compile(gl.FRAGMENT_SHADER, '#define SC ' + scene + '\n' + skyShader));
            gl.bindAttribLocation(program, 0, 'a');
            gl.linkProgram(program);
            if (!gl.getProgramParameter(program, gl.LINK_STATUS)) throw new Error(gl.getProgramInfoLog(program));
            const place = (name) => gl.getUniformLocation(program, name);
            return (programs[scene] = { program, R: place('R'), T: place('T'), Z: place('Z') });
        }

        function drawSky(scene, sceneTime, opacity, time) {
            const p = programOf(scene),
                layout = figures.layout(innerWidth, innerHeight, sceneTime);
            gl.useProgram(p.program);
            gl.uniform2f(p.R, sky.width, sky.height);
            gl.uniform1f(p.T, time);
            gl.uniform4f(p.Z, 0, 0, opacity, (layout.R + layout.u * 0.35) / innerWidth);
            if (opacity < 1) gl.enable(gl.BLEND);
            else gl.disable(gl.BLEND);
            gl.drawArrays(gl.TRIANGLES, 0, 3);
        }

        function resize(canvas, factor) {
            const width = Math.round(innerWidth * factor),
                height = Math.round(innerHeight * factor);
            if (canvas.width !== width || canvas.height !== height) {
                canvas.width = width;
                canvas.height = height;
            }
        }

        function draw(time) {
            const ratio = devicePixelRatio || 1,
                sharp = Math.min(ratio, 2);
            // the sky is soft anyway, fewer pixels save battery
            resize(sky, Math.min(ratio * 0.6, 1) * (innerWidth > 1400 ? 0.8 : 1));
            resize(people, sharp);
            gl.viewport(0, 0, sky.width, sky.height);

            const scene = figures.sceneAt(time),
                fade = scene.x * scene.x * (3 - 2 * scene.x);
            drawSky(scene.k, scene.l, 1, time);
            if (fade > 0) drawSky(scene.n, scene.l - figures.seconds, fade, time);
            ctx.setTransform(sharp, 0, 0, sharp, 0, 0);
            ctx.clearRect(0, 0, innerWidth, innerHeight);
            figures.draw(ctx, innerWidth, innerHeight, time);
            // prepare the next scene early, otherwise the change would jerk
            if (!isStill && scene.l > 2) programOf(scene.n);
        }

        function loop(timestamp) {
            if (isStopped) return;
            requestAnimationFrame(loop);
            if (timestamp - last < FRAME_MS) return;
            const passed = timestamp - (last || timestamp);
            // one long gap alone is not a slow device, e.g. a laptop that was asleep
            slowTime = passed > SLOW_FRAME_MS ? slowTime + Math.min(passed, 1000) : 0;
            if (slowTime >= MAX_SLOW_MS) return stop();
            now += Math.min(passed, 200) / 1000;
            last = timestamp;
            drawOrStop();
        }

        function drawOrStop() {
            if (isStopped) return;
            try {
                draw(now);
            } catch (error) {
                stop();
            }
        }

        function stop() {
            isStopped = true;
            showPhoto();
        }

        sky.addEventListener('webglcontextlost', stop);

        draw(now);
        if (isStill) addEventListener('resize', drawOrStop);
        else requestAnimationFrame(loop);
    }

    function showPhoto() {
        document.querySelectorAll('.login-canvas').forEach((canvas) => canvas.remove());
        document.body.classList.add('login-photo');
    }

    try {
        start();
    } catch (error) {
        showPhoto();
    }
})();
