/**
 * The editor's Keyword pane. It says one thing at a time: linked, or not linked.
 *
 * Written by hand as the browser runs it: there is no build step. Teme gives it React and
 * its own components by name, and draws the pane's frame, its heading and Close.
 *
 * @package TelemaForTeme
 *
 * @since   1.4.0
 */
import { createElement as h, Fragment, useEffect, useRef, useState } from 'react';
import { Button, Field, Input, Notice, Panel, Skeleton, StatusPill, toast, usePluginPage } from '@teme/kit';

const SEARCH_AFTER_MS = 350;
const SENT_AFTER_MS = 4000;

/** "2 hours ago", in the reader's language. */
function ago(at) {
    const seconds = Math.round((Date.now() - new Date(at).getTime()) / 1000);
    if (seconds < 60) {
        return 'Just now';
    }
    const words = new Intl.RelativeTimeFormat(document.documentElement.lang || 'en', { numeric: 'auto' });
    const [unit, size] = [['day', 86400], ['hour', 3600], ['minute', 60]].find(([, s]) => seconds >= s);

    return words.format(-Math.floor(seconds / size), unit);
}

function Keywords({ list, label, busy, onLink }) {
    return h(
        'ul',
        { className: 'telema-list', 'aria-label': label },
        list.map((keyword) =>
            h(
                'li',
                { key: keyword.id, 'data-test': 'telema-keyword' },
                h(
                    Panel,
                    { className: 'telema-keyword' },
                    h(
                        'span',
                        { className: 'telema-main' },
                        h('span', { className: 'telema-title' }, keyword.title),
                        h('span', null, h(StatusPill, { tone: keyword.tone }, keyword.status)),
                        keyword.same ? h('small', null, 'Same as the article’s address') : null,
                    ),
                    h(
                        Button,
                        {
                            type: 'button',
                            size: 'sm',
                            variant: keyword.same ? 'primary' : 'neutral',
                            disabled: busy,
                            'aria-label': `Link to ${keyword.title}`,
                            onClick: () => onLink(keyword),
                        },
                        'Link',
                    ),
                ),
            ),
        ),
    );
}

function Unlinked({ act, reload }) {
    const [closest, setClosest] = useState(null);
    const [words, setWords] = useState('');
    const [found, setFound] = useState(null);
    const [problem, setProblem] = useState('');
    const [busy, setBusy] = useState(false);
    const asked = useRef(0);

    const load = async () => {
        setProblem('');
        const { accepted, reason, data } = await act('closest');
        setClosest(accepted ? data.keywords : []);
        setProblem(accepted ? '' : reason);
    };
    useEffect(() => {
        void load();
    }, []);

    // Only the latest search counts: an earlier one can answer after it.
    useEffect(() => {
        const mine = ++asked.current;
        if (words.trim().length < 2) {
            setFound(null);
            return undefined;
        }
        const wait = setTimeout(async () => {
            const { accepted, reason, data } = await act('search', { words });
            if (mine === asked.current) {
                setFound(accepted ? data.keywords : null);
                setProblem(accepted ? '' : reason);
            }
        }, SEARCH_AFTER_MS);

        return () => clearTimeout(wait);
    }, [words]);

    const link = async (keyword) => {
        setBusy(true);
        const { accepted, reason, data } = await act('link', { id: keyword.id, title: keyword.title });
        setBusy(false);
        if (!accepted) {
            setProblem(reason);
            return;
        }
        toast.success(`Linked to “${data.keyword}”`);
        reload();
    };

    const none = closest !== null && closest.length === 0 && problem === '';

    return h(
        Fragment,
        null,
        h(
            Notice,
            { tone: 'info', title: 'Not linked' },
            none ? 'No free keyword is close to this article’s address or title.' : 'Choose the keyword this article is for.',
        ),
        problem === ''
            ? null
            : h(Notice, { tone: 'warn', action: h(Button, { type: 'button', size: 'sm', variant: 'neutral', onClick: load }, 'Try again') }, problem),
        closest === null
            ? h('div', { className: 'telema-list', 'aria-busy': true, 'aria-label': 'Looking for the closest keywords' }, h(Skeleton, { className: 'h-16' }), h(Skeleton, { className: 'h-16' }))
            : closest.length === 0
              ? null
              : h('section', null, h('h3', { className: 'telema-label' }, 'Closest keywords'), h(Keywords, { list: closest, label: 'Closest keywords', busy, onLink: link })),
        h(
            Field,
            { htmlFor: 'telema-words', label: closest !== null && closest.length > 0 ? 'Find another' : 'Find a keyword' },
            h(Input, {
                id: 'telema-words',
                type: 'search',
                autoComplete: 'off',
                placeholder: 'Some of its words',
                value: words,
                onChange: (event) => setWords(event.target.value),
            }),
        ),
        found === null
            ? null
            : found.length > 0
              ? h(Keywords, { list: found, label: 'Keywords found', busy, onLink: link })
              : h('p', { role: 'status' }, 'No free keyword has those words. One that another article has isn’t listed.'),
    );
}

function Linked({ props, act, reload }) {
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState('');

    // Just linked: its status is on its way, and soon there.
    useEffect(() => {
        if (!props.waiting || props.problem !== null) {
            return undefined;
        }
        const again = setTimeout(reload, SENT_AFTER_MS);

        return () => clearTimeout(again);
    }, [props.waiting, props.problem]);

    // Nobody in Telema was the author when it was last asked. Somebody may have been matched since.
    useEffect(() => {
        if (props.unmatched === null) {
            return;
        }
        void act('writer').then(({ accepted, data }) => {
            if (accepted && data.changed) {
                reload();
            }
        });
    }, [props.unmatched]);

    const unlink = async () => {
        setBusy(true);
        const { accepted, reason } = await act('unlink');
        setBusy(false);
        if (!accepted) {
            setProblem(reason);
            return;
        }
        toast.success('Unlinked. The keyword keeps its status in Telema.');
        reload();
    };
    const fact = (name, value) => h(Fragment, null, h('dt', null, name), h('dd', null, value));

    return h(
        Fragment,
        null,
        h(Notice, { tone: 'ok', title: 'Linked' }, props.same ? 'Its keyword is the article’s address.' : 'This article has its keyword.'),
        h(
            Panel,
            { className: 'telema-card' },
            h('small', null, 'Keyword in Telema'),
            h('p', { className: 'telema-big', 'data-test': 'telema-linked' }, props.keyword),
            h(
                'dl',
                { className: 'telema-facts' },
                fact('Status', h(StatusPill, { tone: props.tone }, props.status)),
                props.writer === null ? null : fact('Writer', props.writer === '' ? 'Nobody yet' : props.writer),
                fact('Last sent', props.sent === null ? 'Not yet' : ago(props.sent)),
            ),
        ),
        props.unmatched === null
            ? null
            : h(
                  Notice,
                  { tone: 'warn', title: `${props.unmatched} isn’t matched to anyone in Telema` },
                  `Match them once, in Telema: ${props.project ?? 'the site'} › Settings › Writers.`,
              ),
        props.problem !== null
            ? h(Notice, { tone: 'warn' }, props.problem)
            : props.waiting
              ? h('p', { role: 'status' }, 'The latest change is on its way.')
              : null,
        problem === '' ? null : h(Notice, { tone: 'warn' }, problem),
        asking
            ? h(
                  Panel,
                  { className: 'telema-card' },
                  h('p', null, h('strong', null, 'Unlink this keyword?'), ' It keeps its status in Telema.'),
                  h(
                      'div',
                      { className: 'telema-buttons' },
                      h(Button, { type: 'button', size: 'sm', variant: 'danger', disabled: busy, autoFocus: true, onClick: unlink }, 'Unlink'),
                      h(Button, { type: 'button', size: 'sm', variant: 'ghost', disabled: busy, onClick: () => setAsking(false) }, 'Cancel'),
                  ),
              )
            : h('div', null, h(Button, { type: 'button', size: 'sm', variant: 'ghost', onClick: () => setAsking(true) }, 'Unlink')),
    );
}

export default function KeywordPane() {
    const { props, act, reload } = usePluginPage();
    const inside = {
        linked: () => h(Linked, { props, act, reload }),
        unlinked: () => h(Unlinked, { act, reload }),
        off: () => h(Notice, { tone: 'warn', title: 'Telema isn’t connected' }, 'Someone who manages plugins connects it, in Plugins › Telema › Settings.'),
        other: () => h(Notice, { tone: 'info' }, 'This kind of content isn’t linked to keywords. Which ones are is chosen in Plugins › Telema › Settings.'),
    }[props.state];

    return h('div', { className: 'telema-pane', 'data-test': 'telema-pane', 'data-state': props.state }, inside ? inside() : null);
}
