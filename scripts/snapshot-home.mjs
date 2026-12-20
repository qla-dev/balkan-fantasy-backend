// Manual export only. The visitor never connects to the relay or to the sports provider.
import assert from 'node:assert/strict';
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { createRequire } from 'node:module';
import { shirtFor } from '../../native/data/kits.ts';

const derbyIds = [17377961, 16275216, 16326452, 16378756, 16384612];
const countries = ['BiH', 'Croatia', 'Serbia', 'Slovenia', 'Montenegro'];
// 4-4-2 followed by four substitutes. Three players from each competition.
const squad = [136705, 888701, 96552, 170541, 1094372, 2081027, 155449, 137095, 1381358, 63896, 94226, 1976046, 1498703, 1986729, 885718];

function download() {
  const WebSocket = createRequire(new URL('../../native/package.json', import.meta.url))('ws');
  const socket = new WebSocket('wss://ws--bk-websocket--9rxlh7qpmd6j.code.run/endpoints/ws', {
    origin: 'https://balkanfantasy.com', handshakeTimeout: 20000,
  });
  const snapshot = { details: {} };
  let next = 0;
  return new Promise((resolve, reject) => {
    const timeout = setTimeout(() => reject(new Error('Incomplete football snapshot')), 90000);
    socket.on('error', reject);
    socket.on('close', () => reject(new Error('Relay closed before snapshot completed')));
    socket.on('message', data => {
      const frame = JSON.parse(data);
      if (frame.type === 'fixtures') snapshot.fixtures = frame.fixtures;
      if (frame.type === 'players') snapshot.clubs = frame.clubs;
      if (frame.type === 'details' && frame.id === derbyIds[next - 1]) {
        const { lineups, stats, incidents } = frame.details;
        if (lineups && stats && incidents) snapshot.details[frame.id] = { lineups, stats, incidents };
      }
      if (!snapshot.fixtures || !snapshot.clubs || Object.keys(snapshot.details).length !== next) return;
      if (next === derbyIds.length) {
        clearTimeout(timeout);
        resolve(snapshot);
      } else socket.send(JSON.stringify({ type: 'watch', id: derbyIds[next++] }));
    });
    socket.once('close', () => clearTimeout(timeout));
  }).finally(() => socket.close());
}

const source = process.argv[2];
const local = file => JSON.parse(readFileSync(join(source, file), 'utf8'));
const { clubs, fixtures, details } = source
  ? { ...local('roster.json'), details: local('derbies.json') }
  : await download();

const matches = derbyIds.map((id, i) => {
  const game = fixtures.find(f => f.id === id);
  assert.equal(game?.country, countries[i]);
  assert.equal(game.status, 'finished');
  const { lineups, incidents, stats } = details[id];
  assert.ok(lineups.home.starters.length && lineups.away.starters.length && incidents.length && stats.match);
  return { game, details: { incidents, lineups, stats } };
});

const people = new Map();
const catalog = clubs.map(({ country, name, players }) => {
  assert.ok(countries.includes(country) && players.length);
  const kitName = name === 'NK Široki Brijeg' ? 'HŠK Široki Brijeg' : name === 'FK Crvena zvezda' ? 'FK Crvena Zvezda' : name;
  const club = { name: kitName, primaryColor: '#24304a', secondaryColor: '#fff' };
  const kit = shirtFor(club, false);
  return {
    name, country, kit: [kit.primary, kit.trim, kit.pattern, shirtFor(club, true).primary],
    players: players.map(p => {
      const id = Number(p.id.replace(/^sp-/, ''));
      assert.ok(Number.isSafeInteger(id) && !people.has(id) && p.price > 0 && p.name);
      assert.ok(['GKP', 'DEF', 'MID', 'FWD'].includes(p.position));
      people.set(id, { ...p, club: name, country });
      return { id, name: p.name.trim(), short: p.webName.trim(), pos: p.position, cost: Math.round(p.price * 10), number: p.shirtNumber };
    }),
  };
}).sort((a, b) => a.name.localeCompare(b.name, 'bs'));
const lineup = squad.map(id => people.get(id));
assert.equal(lineup.map(p => p.position).join(' '), 'GKP DEF DEF DEF DEF MID MID MID MID FWD FWD GKP DEF MID FWD');
assert.equal(new Set(lineup.map(p => p.club)).size, 15);
for (const country of countries) assert.equal(lineup.filter(p => p.country === country).length, 3);
assert.ok(lineup.reduce((sum, p) => sum + Math.round(p.price * 10), 0) <= 1000);
const save = (file, data) => writeFileSync(new URL(file, import.meta.url), JSON.stringify(data) + '\n');
save('../resources/home-players.json', { asOf: new Date().toISOString().slice(0, 10), squad, clubs: catalog });
save('../../native/data/derbies.web.json', matches);
console.log(people.size, 'players,', clubs.length, 'clubs,', matches.length, 'matches');
