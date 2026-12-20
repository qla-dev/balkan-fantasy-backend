(() => {
  const formations = ['4-3-3', '4-4-2', '3-5-2', '3-4-3', '4-5-1', '5-3-2', '5-4-1', '5-2-3'];
  const shirts = document.querySelectorAll('[data-shirt]');
  let shape = 0;

  for (const button of document.querySelectorAll('[data-step]')) {
    button.addEventListener('click', () => {
      shape = (shape + Number(button.dataset.step) + formations.length) % formations.length;
      const formation = formations[shape];
      document.getElementById('shape').textContent = formation;
      let index = 1;
      formation.split('-').map(Number).forEach((count, row) => {
        const gap = Math.min([108, 132, 144][row], [432, 435, 480][row] / count);
        for (let col = 0; col < count; col++) {
          const x = 270 + (col - (count - 1) / 2) * gap;
          shirts[index++].setAttribute('transform', 'translate(' + x + ' ' + [149, 235, 323][row] + ')');
        }
      });
    });
  }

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
