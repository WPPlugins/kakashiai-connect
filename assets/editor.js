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
		if ( isBlockEditor() && block ) {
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

	const marks = window.kakashiaiHighlight;
	const isBlockEditor = () => document.body.classList.contains( 'block-editor-page' );

	let unmark = () => {}; // いま本文に出している色を消す

	/** 指摘ごとに置く「本文の場所を見る」と、場所についてのひとこと。 */
	function makePlace( index ) {
		const place = { button: el( 'button', '本文の場所を見る', 'button button-small' ), note: el( 'p', '', 'description' ) };
		place.button.type = 'button';
		place.button.hidden = true;
		place.button.addEventListener( 'click', () => marks.jump( index ) );
		return place;
	}

	/** 本文に色を付ける。色を出せるのは一度に1組だけで、前の分は消える。 */
	function mark( violations, places, heading, noteOf ) {
		unmark();
		if ( ! marks || ! violations.length ) return;
		const seen = [];
		const off = el( 'button', '本文の色を消す', 'button-link' );
		off.type = 'button';
		off.hidden = true;
		marks.show( violations, ( items ) => {
			items.forEach( ( it, i ) => {
				places[ i ].button.hidden = ! it.found;
				places[ i ].note.textContent = it.inTitle && ! it.found ? 'タイトルの中にあります。' : noteOf( it, !! seen[ i ] );
				seen[ i ] = seen[ i ] || it.found || it.inTitle;
			} );
			off.hidden = ! items.some( ( it ) => it.found );
		} );
		unmark = () => {
			marks.clear();
			places.forEach( ( p ) => {
				p.button.remove();
				p.note.remove();
			} );
			off.remove();
			unmark = () => {};
		};
		off.addEventListener( 'click', () => unmark() );
		heading.after( off );
	}

	const CHANGED = 'この文章は、画面を開いたあとに変更されました。';

	/** 巡回で見つかった指摘は、画面を開いた時点で本文に示す（AI は使わず、回数も減らない）。 */
	function markPublished() {
		const heading = document.getElementById( 'kakashiai-published' );
		if ( ! heading ) return;
		const places = [];
		const violations = Array.from( document.querySelectorAll( '.kakashiai-item[data-severity]' ) ).map( ( item, i ) => {
			const quote = item.querySelector( '.kakashiai-quote' );
			const place = makePlace( i );
			quote.after( place.button, place.note );
			places.push( place );
			return { severity: item.dataset.severity, detected_text: quote.textContent };
		} );
		mark( violations, places, heading, ( it, seen ) => {
			if ( it.found ) return it.loose ? '指摘された文と少し違います。巡回のあとに直した可能性があります。' : '';
			return seen ? CHANGED : 'いまの本文には見つかりません。すでに直したか、本文以外の場所にある可能性があります。';
		} );
	}

	function show( data ) {
		result.replaceChildren();
		const places = [];
		result.append( el( 'p', data.violations.length ? data.violations.length + '件の指摘があります。' : '指摘はありませんでした。' ) );
		if ( data.truncated ) result.append( el( 'p', '文章が長いため、先頭の5,000字だけを確認しました。' ) );
		const rank = { high: 0, medium: 1, low: 2 };
		data.violations.sort( ( a, b ) => rank[ a.severity ] - rank[ b.severity ] ).forEach( ( v, i ) => {
			const item = el( 'details', '', 'kakashiai-item' );
			item.open = v.severity === 'high';
			const summary = el( 'summary' );
			summary.append( el( 'span', LABEL[ v.severity ], 'kakashiai-badge kakashiai-' + v.severity ), ' ' + v.rule_name );
			item.append( summary, el( 'p', v.detected_text, 'kakashiai-quote' ) );
			const place = makePlace( i );
			places.push( place );
			item.append( place.button, place.note );
			if ( v.reason ) item.append( el( 'p', v.reason ) );
			if ( v.suggestion ) {
				const p = el( 'p' );
				p.append( el( 'strong', '修正例' ), el( 'br' ), v.suggestion );
				item.append( p );
			}
			result.append( item );
		} );
		if ( data.disclaimer ) result.append( el( 'p', data.disclaimer, 'description' ) );
		mark( data.violations, places, result.firstChild, ( it, seen ) => {
			if ( it.found ) return '';
			return seen ? 'この文章は、チェックのあとに変更されました。' : '本文の中の場所を特定できませんでした。';
		} );
	}

	function busy( on ) {
		button.textContent = on ? 'チェック中…' : buttonLabel;
		spinner.classList.toggle( 'is-active', on );
	}

	markPublished();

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
