/**
 * Sheepname Anti-spam presentation for WordPress.
 *
 * @license GPL-2.0-or-later
 */
( function () {
	if ( ! window.customElements || customElements.get( 'sheepname-ui' ) ) {
		return;
	}

	const css = `
		:host{display:block!important;box-sizing:border-box;width:100%;margin:12px 0}
		.frame{container-type:inline-size}
		.row{all:initial;box-sizing:border-box;display:grid;align-items:center;
			grid-template-columns:minmax(0,1fr) clamp(108px,100% - 122px,155px);
			column-gap:6px;padding:4px clamp(8px,3%,12px);min-height:46px;
			border:1px solid #d5e0ec;border-radius:10px;background:#f7faff;color:#17233c;
			font:600 14px/1.35 system-ui,sans-serif;direction:ltr;color-scheme:light}
		[role=status]{display:flex;align-items:center;gap:8px;overflow-wrap:anywhere}
		[role=status]::before{content:"";flex:none;box-sizing:border-box;width:21px;height:21px;
			border:2px solid #1460cf;border-right-color:transparent;border-radius:50%;animation:turn 1s linear infinite}
		@keyframes turn{to{transform:rotate(360deg)}}
		@media(prefers-reduced-motion:reduce){[role=status]::before{animation:none}}
		.ok::before,.error::before{display:grid;place-items:center;animation:none;border:none;
			border-radius:6px;background:#087858;color:white;font:700 15px/1 system-ui,sans-serif;content:"✓"}
		.error::before{content:"!";background:#ad382b}
		img{display:block;grid-area:1/2;width:100%;height:auto;aspect-ratio:354.34/54}
		.busy{font-size:13px;line-height:1.25}
		.row:has(.busy){grid-template-columns:minmax(0,1fr) clamp(112px,100% - 184px,155px)}
		.row:has(.error){grid-template-columns:minmax(0,1fr) clamp(112px,100% - 154px,155px);padding-block:9px 5px}
		button{grid-column:1/-1;justify-self:start;padding:5px 0 5px 29px;border:0;background:transparent;color:#134fb9;font:inherit;cursor:pointer;text-decoration:underline}
		button:disabled{opacity:.6;cursor:wait}
		button[hidden]{display:none}
		@container (max-width:285px){
			.row{font-size:13px}
			[role=status]{gap:6px}
			button{padding-left:27px}
		}
		@container (max-width:225px){
			.row,.row:has(.busy),.row:has(.error){grid-template-columns:1fr;row-gap:6px;padding-block:9px}
			img{grid-area:auto;max-width:132px;margin-left:auto}
		}
	`;

	// The edge component owns the live status, retry handler and form lifecycle.
	// Keep those nodes intact and render the whole row inside its shadow boundary.
	class SheepnameUI extends HTMLElement {
		async connectedCallback() {
			await customElements.whenDefined( 'sheepname-captcha' );
			const root = this.parentElement?.shadowRoot;
			const status = root?.querySelector( '[role="status"]' );
			const retry = root?.querySelector( 'button' );
			if ( ! status || ! retry || root.querySelector( '.row' ) ) {
				return;
			}

			const style = document.createElement( 'style' );
			style.textContent = css;
			const row = document.createElement( 'div' );
			row.className = 'row';
			const badge = document.createElement( 'img' );
			badge.src = this.dataset.logo;
			badge.alt = 'Powered by Galactic Group';
			row.append( status, retry, badge );
			const frame = document.createElement( 'div' );
			frame.className = 'frame';
			frame.append( row );
			root.replaceChildren( style, frame );
		}
	}

	customElements.define( 'sheepname-ui', SheepnameUI );
} )();
