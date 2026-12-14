import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import * as sass from 'sass';
import * as esbuild from 'esbuild';
import sharp from 'sharp';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(__dirname, '..');

const DIRS = {
	scss: path.join(ROOT, 'scss'),
	js: path.join(ROOT, 'js'),
	assets: path.join(ROOT, 'assets'),
	dist: path.join(ROOT, 'dist'),
	distCss: path.join(ROOT, 'dist', 'css'),
	distJs: path.join(ROOT, 'dist', 'js'),
	distAssets: path.join(ROOT, 'dist', 'assets'),
};

const isDev = process.argv.includes('--dev');
const RASTER_EXTS = new Set(['.png', '.jpg', '.jpeg']);
const ICON_EXTS = new Set(['.svg', '.ico']);

function walkFiles(dir) {
	if (!fs.existsSync(dir)) return [];
	const results = [];
	for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
		if (entry.name.startsWith('.')) continue;
		const fullPath = path.join(dir, entry.name);
		if (entry.isDirectory()) {
			results.push(...walkFiles(fullPath));
		} else if (entry.isFile()) {
			results.push(fullPath);
		}
	}
	return results;
}

function ensureDir(dir) {
	fs.mkdirSync(dir, { recursive: true });
}

function isIconPath(relPath) {
	const ext = path.extname(relPath).toLowerCase();
	if (ICON_EXTS.has(ext)) return true;
	const parts = relPath.split(path.sep).map((p) => p.toLowerCase());
	return parts.includes('icons') || parts.includes('icon');
}

async function buildScss() {
	if (!fs.existsSync(DIRS.scss)) return;
	const files = walkFiles(DIRS.scss).filter(
		(file) => file.endsWith('.scss') && !path.basename(file).startsWith('_')
	);

	for (const file of files) {
		const rel = path.relative(DIRS.scss, file).replace(/\.scss$/, '.css');
		const outFile = path.join(DIRS.distCss, rel);
		try {
			const result = sass.compile(file, {
				style: isDev ? 'expanded' : 'compressed',
				sourceMap: false,
			});
			ensureDir(path.dirname(outFile));
			fs.writeFileSync(outFile, result.css);
			console.log(`[css] ${rel} (${isDev ? 'expanded' : 'compressed'})`);
		} catch (err) {
			console.error(`[css error] ${rel}:\n${err.message}`);
			if (!isDev) process.exitCode = 1;
		}
	}
}

async function buildJs() {
	if (!fs.existsSync(DIRS.js)) return;

	// Компилируем только верхнеуровневые .js файлы без префикса "_" (модули можно держать в js/modules/ или _*.js)
	const entries = fs
		.readdirSync(DIRS.js, { withFileTypes: true })
		.filter(
			(entry) =>
				entry.isFile() &&
				entry.name.endsWith('.js') &&
				!entry.name.startsWith('_')
		)
		.map((entry) => path.join(DIRS.js, entry.name));

	if (entries.length === 0) return;

	try {
		ensureDir(DIRS.distJs);
		await esbuild.build({
			entryPoints: entries,
			outdir: DIRS.distJs,
			bundle: true,
			minify: !isDev,
			format: 'iife',
			target: ['es2020'],
		});
		console.log(
			`[js] ${entries.map((e) => path.basename(e)).join(', ')} (${isDev ? 'unminified' : 'minified'})`
		);
	} catch (err) {
		console.error(`[js error]:\n${err.message}`);
		if (!isDev) process.exitCode = 1;
	}
}

async function processAsset(srcFile) {
	const rel = path.relative(DIRS.assets, srcFile);
	const ext = path.extname(srcFile).toLowerCase();
	const destFile = path.join(DIRS.distAssets, rel);
	ensureDir(path.dirname(destFile));

	const icon = isIconPath(rel);

	if (RASTER_EXTS.has(ext)) {
		try {
			// 1. Сжатие исходного формата без потери качества
			const pipeline = sharp(srcFile);
			if (ext === '.png') {
				await pipeline
					.clone()
					.png({ compressionLevel: 9, effort: 10 })
					.toFile(destFile);
			} else {
				await pipeline
					.clone()
					.jpeg({ quality: 100, mozjpeg: true })
					.toFile(destFile);
			}

			// 2. Конвертация в lossless WebP для всех картинок, кроме иконок
			if (!icon) {
				const webpDest = destFile.replace(/\.(png|jpe?g)$/i, '.webp');
				await pipeline
					.clone()
					.webp({ lossless: true })
					.toFile(webpDest);
				console.log(`[asset] ${rel} -> compressed + webp`);
			} else {
				console.log(`[icon] ${rel} -> compressed (no webp)`);
			}
			return;
		} catch (err) {
			console.error(`[asset error] ${rel}: ${err.message}`);
		}
	}

	// SVG, ICO и остальные файлы просто переносим без искажений
	fs.copyFileSync(srcFile, destFile);
	console.log(`[asset] ${rel} -> copied`);
}

async function buildAssets() {
	fs.rmSync(DIRS.distAssets, { recursive: true, force: true });
	if (!fs.existsSync(DIRS.assets)) return;

	const files = walkFiles(DIRS.assets);
	await Promise.all(files.map((file) => processAsset(file)));
}

function watchDir(dir, onChange) {
	ensureDir(dir);
	let timer = null;
	fs.watch(dir, { recursive: true }, (_event, filename) => {
		if (!filename || path.basename(filename).startsWith('.')) return;
		clearTimeout(timer);
		timer = setTimeout(() => {
			onChange(filename);
		}, 120);
	});
}

async function run() {
	fs.rmSync(DIRS.dist, { recursive: true, force: true });
	ensureDir(DIRS.dist);

	await Promise.all([buildScss(), buildJs(), buildAssets()]);

	if (!isDev) {
		console.log('[build] Done.');
		return;
	}

	console.log('[dev] Watching scss/, js/, assets/ -> dist/ ...');

	watchDir(DIRS.scss, () => buildScss());
	watchDir(DIRS.js, () => buildJs());
	watchDir(DIRS.assets, (filename) => {
		const fullPath = path.join(DIRS.assets, filename);
		if (fs.existsSync(fullPath) && fs.statSync(fullPath).isFile()) {
			processAsset(fullPath);
		} else {
			buildAssets();
		}
	});
}

run();
