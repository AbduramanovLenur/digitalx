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
	scssPages: path.join(ROOT, 'scss', 'pages'),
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
	if (!fs.existsSync(DIRS.scssPages)) return;
	const files = fs
		.readdirSync(DIRS.scssPages, { withFileTypes: true })
		.filter(
			(entry) =>
				entry.isFile() &&
				entry.name.endsWith('.scss') &&
				!entry.name.startsWith('_')
		)
		.map((entry) => path.join(DIRS.scssPages, entry.name));

	const outExt = isDev ? '.css' : '.min.css';

	for (const file of files) {
		const outName = `${path.basename(file, '.scss')}${outExt}`;
		const outFile = path.join(DIRS.distCss, outName);
		try {
			const result = sass.compile(file, {
				style: isDev ? 'expanded' : 'compressed',
				sourceMap: false,
			});
			const assetsRel = path
				.relative(path.dirname(outFile), DIRS.distAssets)
				.split(path.sep)
				.join('/');
			const css = result.css.replace(
				/(url\(\s*['"]?)(?:@assets\/|(?:\.\.\/)+assets\/)/g,
				`$1${assetsRel}/`
			);
			ensureDir(DIRS.distCss);
			fs.writeFileSync(outFile, css);
			console.log(`[css] ${outName} (${isDev ? 'expanded' : 'compressed'})`);
		} catch (err) {
			console.error(`[css error] ${outName}:\n${err.message}`);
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

	const outExt = isDev ? '.js' : '.min.js';

	try {
		ensureDir(DIRS.distJs);
		await esbuild.build({
			entryPoints: entries,
			outdir: DIRS.distJs,
			entryNames: isDev ? '[name]' : '[name].min',
			bundle: true,
			minify: !isDev,
			format: 'iife',
			target: ['es2020'],
		});
		console.log(
			`[js] ${entries.map((e) => `${path.basename(e, '.js')}${outExt}`).join(', ')} (${isDev ? 'unminified' : 'minified'})`
		);
	} catch (err) {
		console.error(`[js error]:\n${err.message}`);
		if (!isDev) process.exitCode = 1;
	}
}

const activeAssets = new Map();

function writeAtomically(destFile, writeFn) {
	const tmpFile = `${destFile}.${process.pid}.${Date.now()}.tmp`;
	return writeFn(tmpFile)
		.then(() => {
			fs.renameSync(tmpFile, destFile);
		})
		.catch((err) => {
			if (fs.existsSync(tmpFile)) {
				fs.rmSync(tmpFile, { force: true });
			}
			throw err;
		});
}

function getAssetDestPath(srcFile) {
	const rel = path.relative(DIRS.assets, srcFile);
	const ext = path.extname(srcFile).toLowerCase();
	const destFile = path.join(DIRS.distAssets, rel);

	if (RASTER_EXTS.has(ext) && !isIconPath(rel)) {
		return destFile.replace(/\.(png|jpe?g)$/i, '.webp');
	}

	return destFile;
}

function removeEmptyDirs(dir) {
	if (!fs.existsSync(dir)) return;
	for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
		if (!entry.isDirectory()) continue;
		const fullPath = path.join(dir, entry.name);
		removeEmptyDirs(fullPath);
		if (fs.readdirSync(fullPath).length === 0) {
			fs.rmdirSync(fullPath);
		}
	}
}

async function processAssetNow(srcFile) {
	if (!fs.existsSync(srcFile) || !fs.statSync(srcFile).isFile()) return;

	const rel = path.relative(DIRS.assets, srcFile);
	const ext = path.extname(srcFile).toLowerCase();
	const icon = isIconPath(rel);
	const destFile = getAssetDestPath(srcFile);
	ensureDir(path.dirname(destFile));

	if (RASTER_EXTS.has(ext)) {
		try {
			const input = fs.readFileSync(srcFile);

			if (!icon) {
				await writeAtomically(destFile, (tmpFile) =>
					sharp(input).webp({ lossless: true }).toFile(tmpFile)
				);
				console.log(`[asset] ${rel} -> ${path.relative(DIRS.distAssets, destFile)}`);
			} else {
				await writeAtomically(destFile, (tmpFile) => {
					if (ext === '.png') {
						return sharp(input)
							.png({ compressionLevel: 9, effort: 10 })
							.toFile(tmpFile);
					}
					return sharp(input)
						.jpeg({ quality: 100, mozjpeg: true })
						.toFile(tmpFile);
				});
				console.log(`[icon] ${rel} -> compressed`);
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

function processAsset(srcFile) {
	const prev = activeAssets.get(srcFile) || Promise.resolve();
	const next = prev
		.catch(() => {})
		.then(() => processAssetNow(srcFile))
		.finally(() => {
			if (activeAssets.get(srcFile) === next) {
				activeAssets.delete(srcFile);
			}
		});
	activeAssets.set(srcFile, next);
	return next;
}

async function syncAssets(changedFiles = null) {
	ensureDir(DIRS.distAssets);

	const srcFiles = walkFiles(DIRS.assets);
	const expectedDests = new Set(srcFiles.map((file) => getAssetDestPath(file)));

	for (const distFile of walkFiles(DIRS.distAssets)) {
		if (!expectedDests.has(distFile)) {
			fs.rmSync(distFile, { force: true });
			console.log(`[asset removed] ${path.relative(DIRS.distAssets, distFile)}`);
		}
	}
	removeEmptyDirs(DIRS.distAssets);

	const toProcess = srcFiles.filter((srcFile) => {
		const destFile = getAssetDestPath(srcFile);
		if (!fs.existsSync(destFile)) return true;
		if (changedFiles && changedFiles.has(srcFile)) return true;
		return fs.statSync(srcFile).mtimeMs > fs.statSync(destFile).mtimeMs;
	});

	await Promise.all(toProcess.map((file) => processAsset(file)));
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
	const changed = new Set();

	fs.watch(dir, { recursive: true }, (_event, filename) => {
		if (filename && !path.basename(filename).startsWith('.')) {
			changed.add(path.join(dir, filename));
		}
		clearTimeout(timer);
		timer = setTimeout(() => {
			const batch = new Set(changed);
			changed.clear();
			onChange(batch);
		}, 150);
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
	watchDir(DIRS.assets, (changedFiles) => syncAssets(changedFiles));
}

run();
