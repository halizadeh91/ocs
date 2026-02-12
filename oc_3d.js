// OC 3D Background – Optimized and cleaned
import * as THREE from 'https://unpkg.com/three@0.160.0/build/three.module.js';
import { EffectComposer } from 'https://unpkg.com/three@0.160.0/examples/jsm/postprocessing/EffectComposer.js';
import { RenderPass } from 'https://unpkg.com/three@0.160.0/examples/jsm/postprocessing/RenderPass.js';
import { ShaderPass } from 'https://unpkg.com/three@0.160.0/examples/jsm/postprocessing/ShaderPass.js';
import { GLTFLoader } from 'https://unpkg.com/three@0.160.0/examples/jsm/loaders/GLTFLoader.js';

/* ---------------- Flowmap ---------------- */
class Flowmap {
  constructor(renderer, size = 256) {
    this.r = renderer;
    let format = THREE.RGFormat;
    let type = THREE.HalfFloatType;
    
    try {
      const test = new THREE.WebGLRenderTarget(2, 2, { format, type, depthBuffer: false });
      test.dispose();
    } catch (_) {
      format = THREE.RGBAFormat;
      type = THREE.UnsignedByteType;
    }

    const pars = { 
      minFilter: THREE.LinearFilter, 
      magFilter: THREE.LinearFilter, 
      format, 
      type, 
      depthBuffer: false 
    };
    
    this.read = new THREE.WebGLRenderTarget(size, size, pars);
    this.write = new THREE.WebGLRenderTarget(size, size, pars);

    const quad = new THREE.PlaneGeometry(2, 2);
    this.scene = new THREE.Scene();
    this.camera = new THREE.OrthographicCamera(-1, 1, 1, -1, 0, 1);

    this.advectMat = new THREE.ShaderMaterial({
      uniforms: {
        tVel: { value: this.read.texture },
        tSrc: { value: this.read.texture },
        texel: { value: new THREE.Vector2(1 / size, 1 / size) },
        dt: { value: 0.016 },
        dissipation: { value: 0.985 }
      },
      vertexShader: `
        varying vec2 vUv;
        void main() {
          vUv = uv;
          gl_Position = vec4(position, 1.0);
        }
      `,
      fragmentShader: `
        precision highp float;
        varying vec2 vUv;
        uniform sampler2D tVel, tSrc;
        uniform vec2 texel;
        uniform float dt, dissipation;
        
        void main() {
          vec2 vel = texture2D(tVel, vUv).xy;
          vec2 uv = vUv - dt * vel * texel;
          vec2 src = texture2D(tSrc, uv).xy;
          gl_FragColor = vec4(src * dissipation, 0.0, 1.0);
        }
      `
    });

    this.splatMat = new THREE.ShaderMaterial({
      uniforms: {
        tTarget: { value: this.read.texture },
        point: { value: new THREE.Vector2(0.5, 0.5) },
        radius: { value: 0.02 },
        force: { value: new THREE.Vector2(0, 0) }
      },
      vertexShader: `
        varying vec2 vUv;
        void main() {
          vUv = uv;
          gl_Position = vec4(position, 1.0);
        }
      `,
      fragmentShader: `
        precision highp float;
        varying vec2 vUv;
        uniform sampler2D tTarget;
        uniform vec2 point, force;
        uniform float radius;
        
        void main() {
          vec2 d = vUv - point;
          float m = exp(-dot(d, d) / (radius * radius));
          vec2 vel = texture2D(tTarget, vUv).xy + force * m;
          gl_FragColor = vec4(vel, 0.0, 1.0);
        }
      `
    });

    this.mesh = new THREE.Mesh(quad, this.advectMat);
    this.scene.add(this.mesh);
  }

  swap() { 
    const t = this.read; 
    this.read = this.write; 
    this.write = t; 
  }

  splat(x, y, fx, fy, radius) {
    this.splatMat.uniforms.tTarget.value = this.read.texture;
    this.splatMat.uniforms.point.value.set(x, y);
    this.splatMat.uniforms.force.value.set(fx, fy);
    this.splatMat.uniforms.radius.value = radius;
    this.mesh.material = this.splatMat;
    this.r.setRenderTarget(this.write);
    this.r.render(this.scene, this.camera);
    this.r.setRenderTarget(null);
    this.swap();
  }

  step(dt) {
    this.advectMat.uniforms.tVel.value = this.read.texture;
    this.advectMat.uniforms.tSrc.value = this.read.texture;
    this.advectMat.uniforms.dt.value = dt;
    this.mesh.material = this.advectMat;
    this.r.setRenderTarget(this.write);
    this.r.render(this.scene, this.camera);
    this.r.setRenderTarget(null);
    this.swap();
  }
}

/* ---------------- Main ---------------- */
(function main() {
  const cfg = window.OC3DBG || {};
  
  // Check if should only run on home page
  if (cfg.enableOnHomeOnly) {
    const isHome = document.body.classList.contains('home') || 
                   document.body.classList.contains('page-template-default') ||
                   location.pathname === '/' || 
                   location.pathname === '/index.php';
    if (!isHome) {
      console.log('OC3D: Skipping - not on home page');
      return;
    }
  }
  
  if (!cfg.autoInject && !document.getElementById('oc3d-wrap')) return;

  let wrap = document.getElementById('oc3d-wrap');
  let canvas = document.getElementById('oc3d-canvas');
  
  if (!wrap || !canvas) {
    wrap = document.createElement('div');
    wrap.id = 'oc3d-wrap';
    wrap.style.cssText = 'position:fixed;top:0;left:0;right:0;bottom:0;width:100vw;height:100vh;z-index:0;pointer-events:none;background-color:#ffffff!important;overflow:hidden;';
    canvas = document.createElement('canvas');
    canvas.id = 'oc3d-canvas';
    canvas.style.cssText = 'position:absolute;top:0;left:0;width:100%;height:100%;display:block;background-color:#ffffff!important;';
    wrap.appendChild(canvas);
    document.body.prepend(wrap);
  }
  
  // Force pure white backgrounds everywhere
  document.documentElement.style.cssText = 'background:#ffffff!important;background-color:#ffffff!important;';
  document.body.style.cssText += 'background:#ffffff!important;background-color:#ffffff!important;';
  if (wrap) wrap.style.backgroundColor = '#ffffff';
  if (canvas) canvas.style.backgroundColor = '#ffffff';

  /* -------- Renderer -------- */
  const dpr = Math.min(window.devicePixelRatio || 1, 2);
  const renderer = new THREE.WebGLRenderer({ 
    canvas, 
    antialias: true, 
    alpha: false,
    powerPreference: 'high-performance',
    premultipliedAlpha: false
  });
  
  renderer.setPixelRatio(dpr);
  renderer.setSize(window.innerWidth, window.innerHeight);
  renderer.setClearColor(0xffffff, 1.0);
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = cfg.lighting?.exposure ?? 3.5;
  renderer.physicallyCorrectLights = true;
  renderer.shadowMap.enabled = true;
  renderer.shadowMap.type = THREE.PCFSoftShadowMap;

  /* -------- Scene / Camera -------- */
  const scene = new THREE.Scene();
  scene.background = new THREE.Color(0xffffff);
  scene.fog = null;
  
  const isMobile = window.innerWidth <= 768;
  const fov = isMobile ? 70 : 45;
  const cameraZ = isMobile ? 9 : 6;
  const camera = new THREE.PerspectiveCamera(fov, window.innerWidth / window.innerHeight, 0.1, 100);
  camera.position.set(0, 0, cameraZ);

  /* -------- Lights -------- */
  const ambientLight = new THREE.AmbientLight(0xffffff, 1.5);
  scene.add(ambientLight);

  const hemi = new THREE.HemisphereLight(0xffffff, 0xffffff, cfg.lighting?.hemi ?? 3.0);
  scene.add(hemi);

  const key = new THREE.DirectionalLight(0xffffff, cfg.lighting?.key ?? 5.0);
  key.position.set(2.5, 4, 3.6);
  key.castShadow = true;
  key.shadow.mapSize.set(2048, 2048);
  key.shadow.normalBias = 0.02;
  scene.add(key);

  const fill = new THREE.DirectionalLight(0xffffff, cfg.lighting?.fill ?? 3.5);
  fill.position.set(-3, -0.4, 2.6);
  scene.add(fill);

  const rim = new THREE.DirectionalLight(0xffffff, cfg.lighting?.rim ?? 4.0);
  rim.position.set(-2, 2, -3.5);
  scene.add(rim);

  const backLight = new THREE.DirectionalLight(0xffffff, 3.0);
  backLight.position.set(0, 0, -5);
  scene.add(backLight);

  const topLight = new THREE.DirectionalLight(0xffffff, 2.5);
  topLight.position.set(0, 10, 0);
  scene.add(topLight);

  /* -------- Glitter -------- */
  const gcfg = cfg.glitter || {};
  const glitterRig = new THREE.Object3D();
  glitterRig.position.set(
    gcfg.pos?.[0] ?? -3.8,
    gcfg.pos?.[1] ?? 0.6,
    gcfg.pos?.[2] ?? 1.2
  );
  glitterRig.rotation.set(
    gcfg.rot?.[0] ?? 0,
    gcfg.rot?.[1] ?? 0,
    gcfg.rot?.[2] ?? 0
  );
  scene.add(glitterRig);

  const glitter = new THREE.PointLight(0xffffff, 0, 0);
  glitterRig.add(glitter);

  const SWEEP_SPAN = 7.2;
  const AMPLITUDE_Y = 0.3;
  const BASE_LOCAL_Y = 0;
  const BASE_LOCAL_X = -SWEEP_SPAN * 0.5;
  glitter.position.set(BASE_LOCAL_X, BASE_LOCAL_Y, 0);

  /* -------- Content -------- */
  const content = new THREE.Group();
  scene.add(content);

  // Shadow plane - subtle shadow beneath the model
  const shadowPlane = new THREE.Mesh(
    new THREE.PlaneGeometry(20, 20),
    new THREE.ShadowMaterial({ opacity: 0.15 })
  );
  shadowPlane.rotation.x = -Math.PI / 2;
  shadowPlane.position.y = -2;
  shadowPlane.receiveShadow = true;
  scene.add(shadowPlane);

  const fallback = new THREE.Mesh(
    new THREE.IcosahedronGeometry(1.5, 2),
    new THREE.MeshStandardMaterial({
      color: 0xffffff,
      roughness: 0.3,
      metalness: 0.0,
      emissive: 0xffffff,
      emissiveIntensity: 0.15
    })
  );
  fallback.castShadow = true;
  fallback.visible = false;
  content.add(fallback);

  function buildMaterial(m = {}) {
    return new THREE.MeshStandardMaterial({
      color: 0xffffff,
      roughness: 0.3,
      metalness: 0.0,
      emissive: 0xffffff,
      emissiveIntensity: 0.15
    });
  }

  const loader = new GLTFLoader();
  if (cfg.modelUrl) {
    loader.load(
      cfg.modelUrl,
      (gltf) => {
        const model = gltf.scene;
        
        // FORCE white material on EVERY mesh - override everything
        const whiteMaterial = new THREE.MeshStandardMaterial({
          color: 0xffffff,
          roughness: 0.25,
          metalness: 0.0,
          emissive: 0xffffff,
          emissiveIntensity: 0.2,
          flatShading: false
        });
        
        model.traverse((o) => {
          if (o.isMesh) {
            o.castShadow = true;
            o.receiveShadow = false;
            // ALWAYS override material - ignore cfg.materialOverride
            o.material = whiteMaterial;
            o.material.needsUpdate = true;
          }
        });

        const box = new THREE.Box3().setFromObject(model);
        const center = box.getCenter(new THREE.Vector3());
        const size = box.getSize(new THREE.Vector3()).length();
        
        model.position.sub(center);
        
        // Better mobile scaling
        const norm = size > 10 ? 0.3 : (size < 1 ? 2 : 1);
        const mobileScale = isMobile ? 0.6 : 1;
        const userScale = cfg.transform?.scale ?? 1;
        model.scale.setScalar(norm * userScale * mobileScale);

        const p = cfg.transform?.pos ?? [0, 0, 0];
        const r = cfg.transform?.rot ?? [0, 0, 0];
        model.position.add(new THREE.Vector3(p[0], p[1], p[2]));
        model.rotation.set(r[0], r[1], r[2]);

        content.add(model);
      },
      undefined,
      () => { fallback.visible = true; }
    );
  } else {
    fallback.visible = true;
  }

  /* -------- Flowmap -------- */
  const flow = new Flowmap(renderer, 256);
  const mouseEnabled = Boolean(cfg.mouseEffect);
  let last = { x: 0, y: 0, init: false };

  if (mouseEnabled) {
    window.addEventListener('pointermove', (e) => {
      const r = canvas.getBoundingClientRect();
      const u = (e.clientX - r.left) / r.width;
      const v = 1 - (e.clientY - r.top) / r.height;
      
      if (!last.init) {
        last = { x: u, y: v, init: true };
        return;
      }

      let dx = THREE.MathUtils.clamp(u - last.x, -0.07, 0.07);
      let dy = THREE.MathUtils.clamp(v - last.y, -0.07, 0.07);
      const speed = Math.sqrt(dx * dx + dy * dy);
      const radius = THREE.MathUtils.lerp(0.02, 0.12, THREE.MathUtils.smoothstep(speed, 0, 0.07));
      
      flow.splat(u, v, dx * 85, dy * 85, radius);
      last.x = u;
      last.y = v;
    }, { passive: true });
  }

  /* -------- PostFX -------- */
  const composer = new EffectComposer(renderer);
  composer.addPass(new RenderPass(scene, camera));

  // Disable the reveal shader - it's making the background gray!
  // const revealPass = new ShaderPass({...});
  // composer.addPass(revealPass);

  function updateResolution() {
    // No longer needed without reveal pass
  }
  updateResolution();

  /* -------- Animation -------- */
  let glitterStart = 0;
  let glitterActive = false;
  let nextGlitterAt = performance.now() + (gcfg.min ?? 9) * 1000 + Math.random() * ((gcfg.max ?? 16) - (gcfg.min ?? 9)) * 1000;
  let lastTime = performance.now();

  function animate(now) {
    const dt = Math.min(0.05, (now - lastTime) / 1000);
    lastTime = now;

    if (!cfg.frontFacing) {
      content.rotation.x += cfg.rotateX || 0;
      content.rotation.y += cfg.rotateY || 0;
    }

    const duration = gcfg.duration ?? 1200;
    const maxIntensity = gcfg.intensity ?? 1.2;

    if (!glitterActive && now >= nextGlitterAt) {
      glitterActive = true;
      glitterStart = now;
      glitter.position.set(BASE_LOCAL_X, BASE_LOCAL_Y, 0);
    }

    if (glitterActive) {
      const t = (now - glitterStart) / duration;
      if (t >= 1) {
        glitter.intensity = 0;
        glitterActive = false;
        nextGlitterAt = now + (gcfg.min ?? 9) * 1000 + Math.random() * ((gcfg.max ?? 16) - (gcfg.min ?? 9)) * 1000;
      } else {
        glitter.position.x = THREE.MathUtils.lerp(BASE_LOCAL_X, -BASE_LOCAL_X, t);
        glitter.position.y = BASE_LOCAL_Y + Math.sin(t * Math.PI) * AMPLITUDE_Y;
        glitter.intensity = Math.sin(t * Math.PI) * maxIntensity;
      }
    }

    if (mouseEnabled) {
      flow.step(dt);
      // revealPass.uniforms.tFlow.value = flow.read.texture;
    }
    // revealPass.uniforms.uTime.value = now * 0.001;

    composer.render();
    requestAnimationFrame(animate);
  }
  requestAnimationFrame(animate);

  window.addEventListener('resize', () => {
    const w = window.innerWidth;
    const h = window.innerHeight;
    const mobile = w <= 768;
    
    renderer.setSize(w, h, false);
    camera.aspect = w / h;
    camera.fov = mobile ? 70 : 45;
    camera.position.z = mobile ? 9 : 6;
    camera.updateProjectionMatrix();
    composer.setSize(w, h);
    // updateResolution();
  });
})();