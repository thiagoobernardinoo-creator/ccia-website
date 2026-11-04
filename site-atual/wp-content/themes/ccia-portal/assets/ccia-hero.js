/* CCIA — Pétalas de ipê interativas, sem bibliotecas externas.
   Arquivo isolado: não modifica o roteador nem os componentes atuais. */
(() => {
  'use strict';
  const HOST_ID = 'conteudo';
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
  let active = null;

  function mount(hero) {
    if (reduce.matches) return { hero, dispose() {} };

    const canvas = document.createElement('canvas');
    canvas.className = 'ccia-petal-canvas';
    canvas.setAttribute('aria-hidden', 'true');
    hero.append(canvas);
    const ctx = canvas.getContext('2d', { alpha: true });
    if (!ctx) { canvas.remove(); return { hero, dispose() {} }; }

    let w = 0, h = 0, raf = 0, running = false, visible = false;
    let last = 0, burstAt = 0, nextPetal = 0, gust = 0;
    let particles = [];
    const coarse = window.matchMedia('(pointer: coarse)').matches;
    const colors = ['#ffe4db', '#fff2e8', '#ffd9c7', '#fff8ef', '#f2c5bc'];
    const rand = (a, b) => a + Math.random() * (b - a);

    function resize() {
      const r = hero.getBoundingClientRect();
      w = Math.max(1, r.width); h = Math.max(1, r.height);
      const dpr = Math.min(window.devicePixelRatio || 1, 2);
      canvas.width = Math.round(w * dpr);
      canvas.height = Math.round(h * dpr);
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }
    const ro = new ResizeObserver(resize);
    ro.observe(hero);
    resize();

    function spawn(count = 1, xOrigin = null, yOrigin = null) {
      for (let i = 0; i < count && particles.length < (coarse ? 48 : 82); i++) {
        const upper = Math.random() < 0.65;
        const mobile = w <= 760;
        const sourceX = mobile ? rand(.65,.94) * w : (upper ? rand(.77,.98) : rand(.70,.90)) * w;
        const sourceY = mobile ? rand(.49,.73) * h : (upper ? rand(.12,.40) : rand(.46,.68)) * h;
        particles.push({
          x: xOrigin == null ? sourceX : xOrigin + rand(-42, 42),
          y: yOrigin == null ? sourceY : yOrigin + rand(-20, 20),
          vx: rand(-1.45, -.43), vy: rand(.42, 1.3),
          size: rand(3.3, 9.8), angle: rand(-Math.PI, Math.PI),
          spin: rand(-.027,.027), sway: rand(0, 6.28),
          color: colors[Math.floor(rand(0, colors.length))],
          flower: Math.random() < .14, opacity: rand(.72, 1)
        });
      }
    }

    function petal(p) {
      ctx.beginPath();
      ctx.moveTo(0, -p.size * .85);
      ctx.bezierCurveTo(p.size * .85, -p.size * .70, p.size * .82, p.size * .5, 0, p.size);
      ctx.bezierCurveTo(-p.size * .9, p.size * .45, -p.size * .8, -p.size * .65, 0, -p.size * .85);
      ctx.fill();
    }
    function paint(p) {
      ctx.save();
      ctx.translate(p.x, p.y);
      ctx.rotate(p.angle);
      ctx.globalAlpha = p.opacity;
      ctx.fillStyle = p.color;
      ctx.shadowColor = 'rgba(255,229,210,.30)';
      ctx.shadowBlur = p.size * .35;
      if (p.flower) {
        ctx.scale(.65, .65);
        for (let i = 0; i < 5; i++) {
          ctx.save(); ctx.rotate(i * Math.PI * 2 / 5); ctx.translate(0, -p.size*.55);
          petal(p); ctx.restore();
        }
        ctx.fillStyle = '#E8AC78';
        ctx.beginPath(); ctx.arc(0, 0, p.size * .23, 0, 2*Math.PI); ctx.fill();
      } else {
        ctx.scale(1, .67 + .22 * Math.sin(p.sway));
        petal(p);
      }
      ctx.restore();
    }

    function frame(now) {
      if (!running) return;
      raf = requestAnimationFrame(frame);
      if (!visible || document.hidden) { last = now; return; }
      const dt = Math.min((now - (last || now)) / 16.667, 2);
      last = now;
      ctx.clearRect(0,0,w,h);
      if (now >= nextPetal) {
        spawn(coarse ? 1 : (Math.random() < .3 ? 2 : 1));
        nextPetal = now + rand(coarse ? 370 : 260, coarse ? 680 : 550);
      }
      gust *= Math.pow(.97, dt);
      particles = particles.filter(p => {
        p.sway += .025 * dt;
        p.x += (p.vx + Math.sin(p.sway)*.4 + gust*.045) * dt;
        p.y += p.vy * dt;
        p.angle += p.spin * dt;
        if (p.y > h + 30 || p.x < -35 || p.x > w + 35) return false;
        paint(p);
        return true;
      });
    }

    function onMove(e) {
      if (e.pointerType === 'touch') return;
      const r = hero.getBoundingClientRect();
      const x = e.clientX - r.left;
      if (x < w * .48) return;
      const now = performance.now();
      gust = Math.min(17, gust + Math.abs(e.movementX || 0) * .25 + 1);
      if (now - burstAt < 65) return;
      burstAt = now;
      spawn(2 + Math.floor(Math.random() * 3));
    }
    function onDown(e) {
      const r = hero.getBoundingClientRect();
      const x = e.clientX - r.left;
      const y = e.clientY - r.top;
      if (x > w*.40) spawn(coarse ? 7 : 9, x, y);
    }
    hero.addEventListener('pointermove', onMove, { passive:true });
    hero.addEventListener('pointerdown', onDown, { passive:true });

    const io = new IntersectionObserver(entries => {
      visible = entries[0].isIntersecting;
      if (visible && !running) { running = true; last = 0; raf = requestAnimationFrame(frame); }
      if (!visible && running) { running = false; cancelAnimationFrame(raf); }
    }, { threshold:.01 });
    io.observe(hero);

    return {
      hero,
      dispose() {
        running = false; cancelAnimationFrame(raf);
        io.disconnect(); ro.disconnect();
        hero.removeEventListener('pointermove', onMove);
        hero.removeEventListener('pointerdown', onDown);
        canvas.remove(); particles = [];
      }
    };
  }

  function start() {
    const host = document.getElementById(HOST_ID);
    if (!host) return;
    const check = () => {
      const hero = host.querySelector('.home-hero');
      if (active && active.hero !== hero) { active.dispose(); active = null; }
      if (hero && !active) active = mount(hero);
    };
    const observer = new MutationObserver(check);
    observer.observe(host, { childList:true, subtree:true });
    check();
    reduce.addEventListener?.('change', () => {
      if (active) { active.dispose(); active = null; }
      check();
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once:true});
  else start();
})();
