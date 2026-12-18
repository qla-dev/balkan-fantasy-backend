import { execFileSync } from 'node:child_process';
import { cpSync, existsSync, readFileSync, readdirSync, unlinkSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../', import.meta.url));
const native = resolve(process.env.BALKAN_NATIVE_DIR || join(root, '../native'));
const expo = join(native, 'node_modules/expo/bin/cli');
const dist = join(native, 'dist');
const output = join(root, 'public');
if (!existsSync(expo)) throw new Error(`Run npm ci in ${native} first.`);

// Leftor serves the web app and API. The long-running relay runs on Northflank.
const env = {
  ...process.env,
  EXPO_NO_DOTENV: '1',
  NODE_ENV: 'production',
  EXPO_PUBLIC_FOOTBALL_WS_URL: 'wss://ws--bk-websocket--9rxlh7qpmd6j.code.run/endpoints/ws',
};
execFileSync(process.execPath, [expo, 'export', '--platform', 'web', '--clear', '--max-workers', '3'], {
  cwd: native, env, stdio: 'inherit',
});

const html = readFileSync(join(dist, 'index.html'), 'utf8');
const entry = html.match(/src="\/(_expo\/static\/js\/web\/entry-[a-f0-9]+\.js)"/)?.[1];
if (!entry || !existsSync(join(dist, entry))) throw new Error('Missing Expo Router web bundle.');
if (!readFileSync(join(dist, entry), 'utf8').includes(env.EXPO_PUBLIC_FOOTBALL_WS_URL)) {
  throw new Error('Production football WebSocket URL missing from the Expo bundle.');
}
const frameCss = html.match(/href="\/(_expo\/static\/css\/AppFrame-[a-f0-9]+\.css)"/)?.[1];
if (!frameCss || !existsSync(join(dist, frameCss))) throw new Error('Missing desktop frame stylesheet.');

// Copy only Expo outputs. Laravel owns public/index.php and public/.htaccess.
for (const name of ['assets', '_expo', 'favicon.ico', 'index.html', 'ads.txt', 'app-ads.txt']) {
  cpSync(join(dist, name), join(output, name), { recursive: true });
}
const bundles = join(output, '_expo/static/js/web');
for (const name of readdirSync(bundles)) {
  if (/^entry-[a-f0-9]+\.js$/.test(name) && !existsSync(join(dist, '_expo/static/js/web', name))) {
    unlinkSync(join(bundles, name));
  }
}
const styles = join(output, '_expo/static/css');
for (const name of readdirSync(styles)) {
  if (/^AppFrame-[a-f0-9]+\.css$/.test(name) && !existsSync(join(dist, '_expo/static/css', name))) {
    unlinkSync(join(styles, name));
  }
}
console.log('Expo web release installed in public/.');
