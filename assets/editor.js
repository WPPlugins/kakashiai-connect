/* 公開前チェック。結果は外から届く文字なので、必ず textContent で入れる（HTML として扱わない）。 */
( function () {
	const box = document.getElementById( 'kakashiai-draft' );
	if ( ! box ) return;
	const button = document.getElementById( 'kakashiai-check' );
	const left = document.getElementById( 'kakashiai-left' );
	const result = document.getElementById( 'kakashiai-result' );
	const spinner = document.getElementById( 'kakashiai-spinner' );
	const buttonLabel = button.textContent;
	const LABEL = { high: '高', medium: '中', low: '参考' };

	function el( tag, text, className ) {
		const e = document.createElement( tag );
		if ( text ) e.textContent = text;
		if ( className ) e.className = className;
		return e;
	}

	// いま画面で書いている内容（保存前のものも含む）を読む。
	function current() {
		const block = window.wp && wp.data && wp.data.select( 'core/editor' );
		if ( document.body.classList.contains( 'block-editor-page' ) && block ) {
			return { title: block.getEditedPostAttribute( 'title' ) || '', content: block.getEditedPostContent() || '' };
		}
		const title = document.getElementById( 'title' );
		const area = document.getElementById( 'content' );
		const mce = window.tinymce && tinymce.get( 'content' );
		return {
			title: title ? title.value : '',
			content: mce && ! mce.isHidden() ? mce.getContent() : area ? area.value : '',
		};
	}

	function show( data ) {
		result.replaceChildren();
		result.append( el( 'p', data.violations.length ? data.violations.length + '件の指摘があります。' : '指摘はありませんでした。' ) );
		if ( data.truncated ) result.append( el( 'p', '文章が長いため、先頭の5,000字だけを確認しました。' ) );
		const rank = { high: 0, medium: 1, low: 2 };
		data.violations.sort( ( a, b ) => rank[ a.severity ] - rank[ b.severity ] ).forEach( ( v ) => {
			const item = el( 'details', '', 'kakashiai-item' );
			item.open = v.severity === 'high';
			const summary = el( 'summary' );
			summary.append( el( 'span', LABEL[ v.severity ], 'kakashiai-badge kakashiai-' + v.severity ), ' ' + v.rule_name );
			item.append( summary, el( 'p', v.detected_text, 'kakashiai-quote' ) );
			if ( v.reason ) item.append( el( 'p', v.reason ) );
			if ( v.suggestion ) {
				const p = el( 'p' );
				p.append( el( 'strong', '修正例' ), el( 'br' ), v.suggestion );
				item.append( p );
			}
			result.append( item );
		} );
		if ( data.disclaimer ) result.append( el( 'p', data.disclaimer, 'description' ) );
	}

	function busy( on ) {
		button.textContent = on ? 'チェック中…' : buttonLabel;
		spinner.classList.toggle( 'is-active', on );
	}

	button.addEventListener( 'click', async () => {
		button.disabled = true;
		busy( true );
		result.replaceChildren( el( 'p', 'AIが文章を確認しています。1分ほどかかることがあります。', 'kakashiai-busy' ) );
		let remaining = null;
		try {
			const data = await wp.apiFetch( {
				path: '/kakashiai/v1/draft-check',
				method: 'POST',
				data: Object.assign( { post_id: Number( box.dataset.post ) }, current() ),
			} );
			remaining = data.left;
			left.textContent = '残り ' + remaining + '回';
			show( data );
		} catch ( e ) {
			result.replaceChildren( el( 'p', ( e && e.message ) || 'チェックできませんでした。' ) );
		}
		busy( false );
		button.disabled = remaining === 0;
	} );
} )();
