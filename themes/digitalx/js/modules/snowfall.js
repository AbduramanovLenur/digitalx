function randomBetween(min, max) {
	return min + Math.random() * (max - min);
}

function createFlakeSprite(colorStops) {
	const size = 32;
	const half = size / 2;
	const sprite = document.createElement('canvas');
	sprite.width = size;
	sprite.height = size;

	const ctx = sprite.getContext('2d');
	const gradient = ctx.createRadialGradient(half, half, 0, half, half, half);

	colorStops.forEach(([offset, color]) => {
		gradient.addColorStop(offset, color);
	});

	ctx.fillStyle = gradient;
	ctx.fillRect(0, 0, size, size);

	return sprite;
}

function createFlake(width, height, sprites, spawnAnywhere) {
	const depth = Math.random();
	const isNear = depth > 0.78;
	const isMid = depth > 0.35 && !isNear;

	const radius = isNear
		? randomBetween(3.2, 5.2)
		: isMid
			? randomBetween(1.8, 3.2)
			: randomBetween(0.9, 1.8);

	const speedY = isNear
		? randomBetween(46, 72)
		: isMid
			? randomBetween(26, 46)
			: randomBetween(14, 26);

	const opacity = isNear
		? randomBetween(0.55, 0.85)
		: isMid
			? randomBetween(0.35, 0.65)
			: randomBetween(0.18, 0.4);

	return {
		x: randomBetween(0, width),
		y: spawnAnywhere ? randomBetween(-radius, height) : randomBetween(-height * 0.15, -radius * 2),
		depth,
		radius,
		speedY,
		driftX: randomBetween(-6, 12) * (0.5 + depth * 0.5),
		swayAmp: randomBetween(10, 28) * (0.5 + depth * 0.6),
		swaySpeed: randomBetween(0.45, 1.15),
		phase: randomBetween(0, Math.PI * 2),
		pushX: 0,
		pushY: 0,
		opacity,
		sprite: sprites[Math.random() < 0.28 ? 1 : 0],
	};
}

function createSpark(x, y, vx, vy, sprites) {
	const spread = randomBetween(12, 34);
	const angle = randomBetween(0, Math.PI * 2);

	return {
		x: x + randomBetween(-6, 6),
		y: y + randomBetween(-6, 6),
		vx: vx * 0.12 + Math.cos(angle) * spread,
		vy: vy * 0.12 + Math.sin(angle) * spread + randomBetween(12, 28),
		radius: randomBetween(1.4, 3.2),
		life: 0,
		maxLife: randomBetween(0.55, 1.05),
		opacity: randomBetween(0.45, 0.85),
		sprite: sprites[Math.random() < 0.55 ? 1 : 0],
	};
}

export function initSnowfall({
	canvasSelector,
	density = 0.000075,
	minFlakes = 35,
	maxFlakes = 130,
	interactionRadius = 140,
	maxSparks = 42,
}) {
	const canvas = document.querySelector(canvasSelector);
	if (!canvas) return;

	if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
		return;
	}

	const ctx = canvas.getContext('2d');
	if (!ctx) return;

	const sprites = [
		createFlakeSprite([
			[0, 'rgba(255, 255, 255, 1)'],
			[0.45, 'rgba(255, 255, 255, 0.75)'],
			[1, 'rgba(255, 255, 255, 0)'],
		]),
		createFlakeSprite([
			[0, 'rgba(220, 248, 255, 1)'],
			[0.45, 'rgba(165, 232, 246, 0.7)'],
			[1, 'rgba(48, 199, 223, 0)'],
		]),
	];

	const pointer = {
		x: 0,
		y: 0,
		vx: 0,
		vy: 0,
		active: false,
		lastSpawn: 0,
	};

	let width = 0;
	let height = 0;
	let flakes = [];
	let sparks = [];
	let rafId = 0;
	let lastTime = 0;
	let elapsed = 0;

	const syncSize = () => {
		const nextWidth = canvas.clientWidth;
		const nextHeight = canvas.clientHeight;
		if (!nextWidth || !nextHeight) return;

		const dpr = Math.min(window.devicePixelRatio || 1, 2);
		width = nextWidth;
		height = nextHeight;

		canvas.width = Math.round(width * dpr);
		canvas.height = Math.round(height * dpr);
		ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

		const targetCount = Math.round(
			Math.min(maxFlakes, Math.max(minFlakes, width * height * density))
		);

		if (flakes.length < targetCount) {
			const spawnAnywhere = flakes.length === 0;
			while (flakes.length < targetCount) {
				flakes.push(createFlake(width, height, sprites, spawnAnywhere));
			}
		} else if (flakes.length > targetCount) {
			flakes.length = targetCount;
		}
	};

	const onPointerMove = (event) => {
		if (event.pointerType !== 'mouse') return;

		const nextX = event.clientX;
		const nextY = event.clientY;

		if (pointer.active) {
			const dx = nextX - pointer.x;
			const dy = nextY - pointer.y;
			const speed = Math.hypot(dx, dy);

			pointer.vx = Math.max(-420, Math.min(420, dx * 18));
			pointer.vy = Math.max(-420, Math.min(420, dy * 18));

			const now = performance.now();
			if (speed > 4 && now - pointer.lastSpawn > 32 && sparks.length < maxSparks) {
				sparks.push(createSpark(nextX, nextY, pointer.vx, pointer.vy, sprites));
				pointer.lastSpawn = now;
			}
		}

		pointer.x = nextX;
		pointer.y = nextY;
		pointer.active = true;
	};

	const onPointerLeave = () => {
		pointer.active = false;
		pointer.vx = 0;
		pointer.vy = 0;
	};

	const renderFrame = (now) => {
		if (!lastTime) lastTime = now;
		const dt = Math.min((now - lastTime) / 1000, 0.05);
		lastTime = now;
		elapsed += dt;

		ctx.clearRect(0, 0, width, height);

		const damping = Math.pow(0.92, dt * 60);
		pointer.vx *= damping;
		pointer.vy *= damping;

		const wind = Math.sin(elapsed * 0.25) * 14 + Math.sin(elapsed * 0.6) * 6;
		const radiusSq = interactionRadius * interactionRadius;

		for (let i = 0; i < flakes.length; i += 1) {
			const flake = flakes[i];
			const sway = Math.cos(elapsed * flake.swaySpeed + flake.phase) * flake.swayAmp;

			if (pointer.active) {
				const dx = flake.x - pointer.x;
				const dy = flake.y - pointer.y;
				const distSq = dx * dx + dy * dy;

				if (distSq > 0.01 && distSq < radiusSq) {
					const dist = Math.sqrt(distSq);
					const falloff = 1 - dist / interactionRadius;
					const force = falloff * falloff * (0.45 + flake.depth * 0.75);

					flake.pushX += ((dx / dist) * 180 + pointer.vx * 0.32) * force * dt;
					flake.pushY += ((dy / dist) * 140 + pointer.vy * 0.25) * force * dt;
				}
			}

			flake.pushX *= damping;
			flake.pushY *= damping;

			flake.y += (flake.speedY + flake.pushY) * dt;
			flake.x += (flake.driftX + wind * (flake.radius / 5) + sway * 0.35 + flake.pushX) * dt;

			const pad = flake.radius * 2;
			if (flake.y > height + pad) {
				flake.y = -pad;
				flake.x = randomBetween(0, width);
				flake.pushX = 0;
				flake.pushY = 0;
			} else if (flake.y < -pad * 3) {
				flake.y = -pad;
			}

			if (flake.x > width + pad) {
				flake.x = -pad;
			} else if (flake.x < -pad) {
				flake.x = width + pad;
			}

			const diameter = flake.radius * 2;
			ctx.globalAlpha = flake.opacity;
			ctx.drawImage(
				flake.sprite,
				flake.x - flake.radius,
				flake.y - flake.radius,
				diameter,
				diameter
			);
		}

		let writeIndex = 0;
		for (let i = 0; i < sparks.length; i += 1) {
			const spark = sparks[i];
			spark.life += dt;

			if (spark.life >= spark.maxLife) continue;

			spark.vx *= damping;
			spark.vy = spark.vy * damping + 24 * dt;
			spark.x += spark.vx * dt;
			spark.y += spark.vy * dt;

			const progress = spark.life / spark.maxLife;
			const alpha = spark.opacity * (1 - progress) * (1 - progress);
			const radius = spark.radius * (1 - progress * 0.35);
			const diameter = radius * 2;

			ctx.globalAlpha = alpha;
			ctx.drawImage(
				spark.sprite,
				spark.x - radius,
				spark.y - radius,
				diameter,
				diameter
			);

			sparks[writeIndex] = spark;
			writeIndex += 1;
		}
		sparks.length = writeIndex;

		ctx.globalAlpha = 1;
		rafId = requestAnimationFrame(renderFrame);
	};

	const start = () => {
		if (rafId) return;
		lastTime = 0;
		rafId = requestAnimationFrame(renderFrame);
	};

	const stop = () => {
		if (!rafId) return;
		cancelAnimationFrame(rafId);
		rafId = 0;
	};

	syncSize();
	start();

	window.addEventListener('pointermove', onPointerMove, { passive: true });
	document.addEventListener('mouseleave', onPointerLeave);

	if (typeof ResizeObserver !== 'undefined') {
		const observer = new ResizeObserver(syncSize);
		observer.observe(canvas);
	} else {
		window.addEventListener('resize', syncSize, { passive: true });
	}

	document.addEventListener('visibilitychange', () => {
		if (document.hidden) {
			stop();
		} else {
			start();
		}
	});
}
