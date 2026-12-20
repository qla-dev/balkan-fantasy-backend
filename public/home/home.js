(() => {
  const byId = id => document.getElementById(id);
  const directory = JSON.parse(byId('directory').textContent);
  const labels = JSON.parse(byId('terms').textContent);
  const normalize = text => text.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '').replaceAll('đ', 'dj');
  const players = directory.clubs.flatMap(club => club.players.map(p => ({
    ...p, club: club.name, country: club.country, kit: club.kit, search: normalize([p.name, p.short, club.name].join(' ')),
  }))).sort((a, b) => b.cost - a.cost || a.name.localeCompare(b.name));
  const playerMap = new Map(players.map(player => [player.id, player]));
  let squad = directory.squad.map(id => playerMap.get(id));
  const roles = ['GKP', 'DEF', 'MID', 'FWD'];
  const formations = ['4-4-2', '4-3-3', '3-5-2', '3-4-3', '4-5-1', '5-3-2', '5-4-1', '5-2-3'];
  const shirts = document.querySelectorAll('[data-shirt]');
  const stripes = 'M-15-21h5v46h-5zM-2-21h5v46h-5zM11-21h5v46h-5z';
  const patterns = {
    stripes, zeljo: stripes, celje: stripes, arsenal: stripes, decic: stripes, bokelj: stripes,
    sash: 'M-18 9L13-22L20-19L-18 20Z', halves: 'M0-21H17V25H0Z',
    hoops: 'M-17-12h34v6h-34zM-17 0h34v6h-34zM-17 12h34v6h-34z',
  };
  let shape = 0;
  function drawSquad() {
    const formation = formations[shape];
    byId('shape').textContent = formation;
    const starters = new Set();
    [1, ...formation.split('-').map(Number)].forEach((count, row) => {
      const gap = Math.min([0, 108, 112, 144][row], [0, 432, 445, 480][row] / count);
      const line = squad.filter(p => p.pos === roles[row]);
      // Keep the captain and deputy on the field with a lone striker or two midfielders.
      if (row === 3 && count === 1) line[0] = squad[10];
      if (row === 2 && count === 2) line[1] = squad[7];
      for (const [col, player] of line.slice(0, count).entries()) {
        const node = shirts[starters.size];
        starters.add(player);
        const x = 270 + (col - (count - 1) / 2) * gap;
        node.setAttribute('transform', 'translate(' + x + ' ' + [54,139,224,311][row] + ')');
        const [base, trim, pattern, keeper] = player.kit;
        node.style.setProperty('--shirt', row ? base : keeper);
        node.style.setProperty('--trim', row ? trim : '#fff');
        node.querySelector('.pattern').setAttribute('d', row ? patterns[pattern] || '' : '');
        node.querySelector('.number').textContent = player.number ?? '';
        const band = node.querySelector('.armband');
        const captain = player === squad[10];
        band.setAttribute('visibility', captain || player === squad[7] ? 'visible' : 'hidden');
        band.querySelector('circle').setAttribute('fill', captain ? '#ffd250' : '#191723');
        band.querySelector('text').setAttribute('fill', captain ? '#191723' : '#fff');
        band.querySelector('text').textContent = captain ? 'C' : 'V';
        const width = count === 5 ? 82 : 102;
        const tag = node.querySelector('.tag');
        tag.setAttribute('width', width);
        tag.setAttribute('x', -width / 2);
        const name = node.querySelector('.name');
        name.textContent = player.short;
        if (name.getComputedTextLength() > width - 8) {
          name.textContent = player.short.replace(/^\S\.\s*/, '');
          while (name.getComputedTextLength() > width - 8 && name.textContent.length > 2) {
            name.textContent = name.textContent.slice(0, -2) + '…';
          }
        }
      }
    });
    byId('bench-list').replaceChildren(...squad.filter(p => !starters.has(p)).map(player => {
      const item = document.createElement('li');
      item.textContent = player.short;
      return item;
    }));
    byId('bank').textContent = money(bank());
  }

  for (const button of document.querySelectorAll('[data-step]')) {
    button.addEventListener('click', () => {
      shape = (shape + Number(button.dataset.step) + formations.length) % formations.length;
      drawSquad();
    });
  }

  // Prices use tenths of a million, including the balance and all affordability checks.
  const money = cost => (cost / 10).toFixed(1).replace('.', document.documentElement.lang === 'en' ? '.' : ',') + 'm';
  const bank = () => 1000 - squad.reduce((sum, player) => sum + player.cost, 0);
  const filters = [byId('search'), byId('club'), byId('role')];
  const swap = byId('swap');
  const outgoing = byId('outgoing');
  let incoming;

  function checkSwap(leaving, incoming) {
    const balance = bank() + leaving.cost - incoming.cost;
    const sameClub = squad.filter(p => p !== leaving && p.club === incoming.club).length;
    const error = sameClub >= 2 ? labels.limit : balance < 0 ? labels.insufficient : '';
    return { balance, error };
  }

  function compare() {
    const { balance, error } = checkSwap(squad[outgoing.value], incoming);
    byId('balance').textContent = error || labels.after + ' · ' + money(balance);
    byId('confirm').disabled = Boolean(error);
  }

  function preview(player) {
    incoming = player;
    byId('incoming').textContent = player.name + ' · ' + player.club + ' · ' + money(player.cost);
    outgoing.replaceChildren(...squad.flatMap((p, index) =>
      p.pos === player.pos ? [new Option(p.short + ' · ' + p.club + ' · ' + money(p.cost), index)] : []));
    const allowed = squad.findIndex(p => p.pos === player.pos && !checkSwap(p, player).error);
    if (allowed >= 0) outgoing.value = allowed;
    compare();
    swap.showModal();
  }

  let page = 0;
  const size = 6;
  const prices = byId('players');
  // Offer affordable starting choices across the leagues before the full price list.
  function recommendations() {
    const picks = [];
    const leagues = ['BiH', 'Serbia', 'Croatia', 'Slovenia', 'Montenegro', 'BiH'];
    for (const [i, role] of ['FWD','MID','DEF','GKP','MID','DEF'].entries()) {
      const pick = players.find(p => p.pos === role && p.country === leagues[i] && !squad.includes(p)
        && !picks.some(other => other.club === p.club)
        && squad.some(out => out.pos === role && !checkSwap(out, p).error));
      if (pick) picks.push(pick);
    }
    return picks.concat(players.filter(p => !picks.includes(p)));
  }
  function renderMarket() {
    const [query, club, pos] = filters.map(input => input.value);
    const terms = normalize(query.trim()).split(/\s+/);
    const results = !query && !club && !pos ? recommendations()
      : players.filter(p => (!club || p.club === club) && (!pos || p.pos === pos)
        && terms.every(term => p.search.includes(term)));
    const start = page * size;
    const visible = results.slice(start, start + size);
    prices.replaceChildren(...visible.map(player => {
      const row = document.createElement('button');
      row.type = 'button';
      row.innerHTML = '<span class="pos"></span><span class="person"><b></b><small></small></span><b class="cost"></b><span class="trade"></span>';
      row.querySelector('.pos').textContent = player.pos;
      row.querySelector('.person b').textContent = player.name;
      row.querySelector('small').textContent = player.club;
      row.querySelector('.cost').textContent = money(player.cost);
      row.disabled = squad.includes(player);
      row.querySelector('.trade').textContent = row.disabled ? labels.inTeam : '⇄';
      row.onclick = () => preview(player);
      return row;
    }));
    if (!visible.length) prices.textContent = labels.empty;
    byId('range').textContent = results.length ? (start + 1) + '–' + (start + visible.length) + ' / ' + results.length : '0';
    byId('previous').disabled = page === 0;
    byId('next').disabled = start + visible.length >= results.length;
  }

  filters.forEach(input => input.oninput = () => { page = 0; renderMarket(); });
  byId('next').onclick = () => { page++; renderMarket(); };
  byId('previous').onclick = () => { page--; renderMarket(); };
  outgoing.onchange = compare;
  byId('cancel').onclick = () => swap.close();
  byId('confirm').onclick = () => {
    byId('last-swap').textContent = squad[outgoing.value].short + ' → ' + incoming.short;
    squad[outgoing.value] = incoming;
    swap.close();
    byId('reset').hidden = false;
    drawSquad();
    if ([...byId('bench-list').children].some(li => li.textContent === incoming.short)) {
      document.querySelector('.bench-list').open = true;
    }
    renderMarket();
  };
  byId('reset').onclick = () => {
    byId('last-swap').textContent = '';
    squad = directory.squad.map(id => playerMap.get(id));
    byId('reset').hidden = true;
    drawSquad();
    renderMarket();
  };
  drawSquad();
  renderMarket();

  const positions = document.querySelectorAll('[data-position]');
  const cells = [...document.querySelectorAll('[data-points]')];
  for (const button of positions) {
    button.addEventListener('click', () => {
      positions.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
      const points = cells.map(cell => {
        const value = Number(cell.dataset.points.split(',')[button.dataset.position]);
        cell.textContent = value > 0 ? '+' + value : value < 0 ? '−' + Math.abs(value) : '–';
        return value;
      });
      const parts = points.slice(1, 4);
      const total = parts.reduce((a, b) => a + b);
      document.getElementById('equation').textContent = parts.join(' + ');
      document.getElementById('total').textContent = total;
      document.getElementById('captain').textContent = total * 2;
      document.getElementById('triple').textContent = total * 3;
    });
  }

  const languages = document.querySelector('.languages');
  document.addEventListener('click', event => {
    if (!languages.contains(event.target)) languages.open = false;
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && languages.open) {
      languages.open = false;
      languages.querySelector('summary').focus();
    }
  });
})();
