/*
 * 公開前チェックの指摘を、編集画面の本文の上に色で示す（ブロックエディタと、旧エディタのビジュアルタブ）。
 *
 * CSS Custom Highlight API を使い、記事の HTML には何も足さない（保存される内容は変わらない）。
 * 対応していないブラウザでは色は付かず、「本文の場所を見る」だけが使える。
 */
( function () {
	const LEVELS = [ 'low', 'medium', 'high' ];
	const PREFIX = 'kakashiai-';
	const CSS_TEXT =
		'::highlight(kakashiai-high){background-color:#fbd5d0;color:#1e1e1e;text-decoration:underline 2px #b32d1a}' +
		'::highlight(kakashiai-medium){background-color:#fbe7ab;color:#1e1e1e;text-decoration:underline 2px #96690a}' +
		'::highlight(kakashiai-low){text-decoration:underline 1px #646970}' +
		'::highlight(kakashiai-active){background-color:#2271b1;color:#fff}';
	// AI の引用は、記号・空白・全角半角が本文と違うことがある。比べるときはどちらも落とす。
	const IGNORED = /[\s\u200b\ufeff「」『』｢｣（）()［］[\]【】、。，．,.・･!！?？…‥:：;；"'“”‘’〜~\-–—•*＊※]/;
	const SKIP = 'button,script,style,.components-placeholder,.block-list-appender';
	const MAX_CHARS = 20000; // 判定に送る長さの上限と同じ

	let items = [];
	let onChange = null;
	let timer = 0;
	let watched = null;
	let shownAt = 0;
	let activeTimer = 0;
	let firstSeen = 0; // 本文を最初に読めた時刻

	const isBlockEditor = () => document.body.classList.contains( 'block-editor-page' );

	function later( ms ) {
		if ( ! items.length ) return;
		clearTimeout( timer );
		timer = setTimeout( refresh, ms );
	}

	/** 旧エディタのビジュアルタブ。テキストタブを開いているあいだは null。 */
	function classicCanvas() {
		const mce = window.tinymce && window.tinymce.get( 'content' );
		if ( ! mce || ! mce.initialized || mce.isHidden() ) return null;
		if ( watched !== mce ) {
			watched = mce;
			mce.on( 'input change undo redo SetContent', () => later( 300 ) );
		}
		return { doc: mce.getDoc(), win: mce.getWin(), root: mce.getBody() };
	}

	/** 本文を表示している文書。WordPress の版やテーマによって iframe の中のことがある。 */
	function canvas() {
		if ( ! isBlockEditor() ) return classicCanvas();
		const frame = document.querySelector( 'iframe[name="editor-canvas"]' );
		const doc = frame ? frame.contentDocument : document;
		const root = doc && doc.querySelector( '.is-root-container' );
		return root ? { doc, win: doc.defaultView, root } : null;
	}

	/** 本文を1本の文字列にし、各文字がどのテキストノードの何文字目かを覚える。 */
	function readText( c ) {
		const chars = [];
		const at = [];
		[ c.doc.querySelector( '.editor-post-title' ), c.root ].forEach( ( part ) => {
			if ( ! part ) return;
			const walker = c.doc.createTreeWalker( part, 4 /* テキストだけ */ );
			for ( let node = walker.nextNode(); node && chars.length < MAX_CHARS; node = walker.nextNode() ) {
				if ( node.parentElement.closest( SKIP ) ) continue;
				let i = 0;
				for ( const ch of node.data ) {
					for ( const n of ch.normalize( 'NFKC' ) ) {
						if ( IGNORED.test( n ) ) continue;
						// 1文字が2つの符号でできていることがあるので、符号ごとに位置を入れる
						for ( let k = 0; k < n.length; k++ ) at.push( { node, start: i, end: i + ch.length } );
						chars.push( n );
					}
					i += ch.length;
				}
			}
			chars.push( '\n' ); // タイトルと本文をまたいで一致させない
			at.push( null );
		} );
		return { text: chars.join( '' ), at };
	}

	function normalize( s ) {
		return Array.from( String( s ).normalize( 'NFKC' ) ).filter( ( ch ) => ! IGNORED.test( ch ) ).join( '' );
	}

	/** a と b に共通する最も長い部分。 */
	function longestCommon( a, b ) {
		let best = { a: 0, b: 0, length: 0 };
		let prev = new Uint16Array( b.length + 1 );
		for ( let i = 0; i < a.length; i++ ) {
			const row = new Uint16Array( b.length + 1 );
			for ( let k = 0; k < b.length; k++ ) {
				if ( a[ i ] !== b[ k ] ) continue;
				row[ k + 1 ] = prev[ k ] + 1;
				if ( row[ k + 1 ] > best.length ) {
					best = { a: i + 1 - row[ k + 1 ], b: k + 1 - row[ k + 1 ], length: row[ k + 1 ] };
				}
			}
			prev = row;
		}
		return best;
	}

	/**
	 * AI の引用に言葉の抜けや足しがあるとき、本文の中で対応する部分を返す。
	 * 最も長く一致する部分を軸に、その前後の近くで残りも一致するかを見る。
	 * 引用の6割以上が一致しなければ、別の文の可能性があるので空を返す。
	 */
	function closest( text, quote ) {
		const core = longestCommon( quote, text );
		if ( core.length < 6 ) return '';
		const word = quote.substr( core.a, core.length );
		const before = quote.slice( 0, core.a );
		const after = quote.slice( core.a + core.length );
		const GAP = 10;
		let best = { hit: 0, text: '' };
		for ( let i = text.indexOf( word ); i !== -1; i = text.indexOf( word, i + 1 ) ) {
			let from = i;
			let to = i + word.length;
			let hit = word.length;
			const left = before ? text.slice( Math.max( 0, i - before.length - GAP ), i ) : '';
			const l = longestCommon( before, left );
			if ( l.length >= 3 ) {
				from = i - left.length + l.b;
				hit += l.length;
			}
			const r = longestCommon( after, after ? text.slice( to, to + after.length + GAP ) : '' );
			if ( r.length >= 3 ) {
				to += r.b + r.length;
				hit += r.length;
			}
			if ( hit > best.hit ) best = { hit, text: text.slice( from, to ) };
		}
		return best.hit >= quote.length * 0.6 && ! best.text.includes( '\n' ) ? best.text : '';
	}

	function rangesOf( c, page, needle ) {
		const out = [];
		if ( needle.length < 2 ) return out;
		for ( let i = page.text.indexOf( needle ); i !== -1; i = page.text.indexOf( needle, i + needle.length ) ) {
			const a = page.at[ i ];
			const b = page.at[ i + needle.length - 1 ];
			const range = c.doc.createRange();
			range.setStart( a.node, a.start );
			range.setEnd( b.node, b.end );
			out.push( range );
			// 短い言葉は別の意味で使われていることがあるので、最初の1か所だけにする
			if ( needle.length < 6 ) break;
		}
		return out;
	}

	function paint( c ) {
		const { CSS, Highlight } = c.win;
		if ( ! CSS || ! CSS.highlights || ! Highlight ) return;
		if ( ! c.doc.getElementById( 'kakashiai-highlight-css' ) ) {
			const style = c.doc.createElement( 'style' );
			style.id = 'kakashiai-highlight-css';
			style.textContent = CSS_TEXT;
			c.doc.head.append( style );
		}
		LEVELS.forEach( ( level, priority ) => {
			const ranges = items.filter( ( it ) => it.severity === level ).flatMap( ( it ) => it.ranges );
			const h = new Highlight( ...ranges );
			h.priority = priority;
			CSS.highlights.set( PREFIX + level, h );
		} );
	}

	/** 本文が変わるたびに探し直す。書き換えた文は見つからなくなるので、色も消える。 */
	function refresh() {
		const c = canvas();
		if ( ! c ) {
			// 画面を開いた直後は本文がまだない。コードエディターなどの場合もあるので、30秒でやめる
			if ( items.length && Date.now() - shownAt < 30000 ) later( 500 );
			return;
		}
		if ( ! firstSeen ) {
			// 本文の中身は少し遅れて入ることがあるので、間を置いてもう一度探す
			firstSeen = Date.now();
			[ 1500, 5000 ].forEach( ( ms ) => setTimeout( () => later( 0 ), ms ) );
		}
		const page = readText( c );
		// 旧エディタのタイトルは入力欄なので色を付けられない。場所だけ伝える
		const input = isBlockEditor() ? null : document.getElementById( 'title' );
		const title = input ? normalize( input.value ) : '';
		items.forEach( ( it ) => {
			// あいまいに探すのは見つかるまでの最初だけ。あとは一致した文字どおりに探し、直した文に色を残さない
			if ( null === it.needle || ( '' === it.needle && Date.now() - firstSeen < 6000 ) ) {
				it.needle = page.text.includes( it.quote ) ? it.quote : closest( page.text, it.quote );
				it.loose = it.needle !== it.quote;
			}
			it.ranges = rangesOf( c, page, it.needle );
			it.inTitle = it.quote.length > 1 && title.includes( it.quote );
			it.found = it.ranges.length > 0;
		} );
		paint( c );
		if ( onChange ) onChange( items );
	}

	function clear() {
		items = [];
		onChange = null;
		const c = canvas();
		if ( c && c.win.CSS && c.win.CSS.highlights ) {
			LEVELS.concat( 'active' ).forEach( ( name ) => c.win.CSS.highlights.delete( PREFIX + name ) );
		}
	}

	/** 指摘を本文に示す。changed には、場所が見つかったか（found）を持つ配列を、指摘と同じ順で渡す。 */
	function show( violations, changed ) {
		clear();
		items = violations.map( ( v ) => ( { severity: v.severity, quote: normalize( v.detected_text ), needle: null, loose: false, ranges: [], found: false, inTitle: false } ) );
		onChange = changed;
		shownAt = Date.now();
		firstSeen = 0;
		refresh(); // 本文が表示されていなければ、表示されたときに探す
	}

	function jump( index ) {
		refresh();
		const c = canvas();
		const range = c && items[ index ] && items[ index ].ranges[ 0 ];
		if ( ! range ) return;
		range.startContainer.parentElement.scrollIntoView( { block: 'center' } );
		if ( ! c.win.CSS || ! c.win.CSS.highlights ) return;
		const h = new c.win.Highlight( range );
		h.priority = 9;
		c.win.CSS.highlights.set( 'kakashiai-active', h );
		clearTimeout( activeTimer );
		activeTimer = setTimeout( () => c.win.CSS.highlights.delete( 'kakashiai-active' ), 2000 );
	}

	if ( window.wp && wp.data ) {
		wp.data.subscribe( () => later( 300 ) );
	}
	// 旧エディタの「ビジュアル」「テキスト」の切り替えとタイトルの入力
	document.addEventListener( 'click', ( e ) => {
		if ( e.target.closest( '.wp-switch-editor' ) ) later( 800 );
	} );
	document.addEventListener( 'input', ( e ) => {
		if ( 'title' === e.target.id ) later( 300 );
	} );

	window.kakashiaiHighlight = { show, clear, jump };
} )();
