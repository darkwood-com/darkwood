document.addEventListener('DOMContentLoaded', () => {
	const play = document.getElementById('play');
	if (!play) {
		return;
	}

	const url = play.dataset.playUrl;

	play.addEventListener('click', (e) => {
		const target = e.target.closest('a.go');
		if (!target) return;

		e.preventDefault();
		if (play.getAttribute('aria-busy') === 'true') return;
		play.setAttribute('aria-busy', 'true');

		const data = Object.entries(target.dataset)
			.map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(value)}`)
			.join('&');

		fetch(`${url}?${data}`, {
			headers: {
				'X-Requested-With': 'XMLHttpRequest'
			}
		})
			.then(response => response.text())
			.then(html => {
				play.innerHTML = html;
				const reward = play.querySelector('#game-reward');
				if (reward) {
					document.querySelectorAll('.dw-balance [data-wallet-amount]').forEach(amount => {
						amount.textContent = reward.dataset.balance;
					});
				}
			})
			.finally(() => play.removeAttribute('aria-busy'));
	});
});
