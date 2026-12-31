"""Small navigation and file type pictograms. Decorative beside HTML labels."""

STROKES = {
    'download': 'M12 3v12m-5-5 5 5 5-5M3 16v3a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-3',
    'book': 'M2 4q5-2 10 1 5-3 10-1v16q-5-2-10 1-5-3-10-1zM12 5v16',
    'folder': 'M2 6a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2ZM2 10h20',
    'data': 'M4 6a8 3.5 0 1 0 16 0 8 3.5 0 1 0-16 0m0 0v12a8 3.5 0 0 0 16 0V6M4 12a8 3.5 0 0 0 16 0',
    'plugin': 'M4 21h6a3 3 0 1 1 5 0h4v-6a3 3 0 1 0 0-5V6h-5a3 3 0 1 0-5 0H4v5a3 3 0 1 1 0 5z',
    'brush': 'M8 15l9-12a2.6 2.6 0 0 1 4 3L10 17M2 21c4-1 1-5 5-6 5-1 5 8-5 6Z',
    'globe': 'M2.5 12a9.5 9.5 0 1 0 19 0 9.5 9.5 0 1 0-19 0M2.5 12h19M12 2.5q-8 9.5 0 19 8-9.5 0-19',
    'arrow': 'M4 12h16m-7-7 7 7-7 7',
    'plus': 'M5 12h14M12 5v14',
    'menu': 'M3 8h18M3 16h18',
    'check': 'm5 12 5 5 10-11',
    'shield': 'M12 2 3.5 6v5c0 6 5 9 8.5 11 3.5-2 8.5-5 8.5-11V6ZM8.5 12l2.5 2.5 5-5',
    'copy': 'M9 9h12v12H9zM15 5V3H3v12h2',
    'lock': 'M5 10h14v11H5ZM8 10V7a4 4 0 0 1 8 0v3',
    'close': 'M5 5l14 14M5 19 19 5',
    'search': 'M17 10A7 7 0 1 1 3 10a7 7 0 0 1 14 0ZM15 15l6 6',
}
GITHUB = 'M12 .6a11.7 11.7 0 0 0-3.7 22.8c.6.1.8-.2.8-.6v-2.2c-3.3.7-4-1.4-4-1.4-.5-1.4-1.3-1.7-1.3-1.7-1.1-.8.1-.8.1-.8 1.2.1 1.8 1.2 1.8 1.2 1 1.8 2.7 1.3 3.4 1 .1-.8.4-1.3.8-1.6-2.6-.3-5.4-1.3-5.4-5.9 0-1.3.5-2.3 1.2-3.2-.1-.3-.5-1.5.1-3.2 0 0 1-.3 3.3 1.2a11.5 11.5 0 0 1 6 0C17.3 4.7 18.3 5 18.3 5c.6 1.7.2 2.9.1 3.2.8.9 1.2 1.9 1.2 3.2 0 4.6-2.8 5.6-5.4 5.9.5.4.8 1.1.8 2.2v3.3c0 .4.2.7.8.6A11.7 11.7 0 0 0 12 .6Z'


def icon(name):
    if name == "github":
        body = f'<path fill="currentColor" d="{GITHUB}"/>'
    else:
        body = f'<path d="{STROKES[name]}" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"/>'
    return f'<svg aria-hidden="true" class="icon i-{name}" width="24" height="24" viewBox="0 0 24 24">{body}</svg>'

STROKES.update({
    'play': 'M6 4.5q0-2 1.7-1l12 7.4q1.7 1.1 0 2.2l-12 7.4q-1.7 1-1.7-1z',
    'restart': 'M4 11a8.2 8.2 0 1 1 2 7M4 5v6h6',
    'swap': 'M3 7h17l-4-4M21 17H4l4 4',
    'archive': 'M3 4h18v5H3ZM5 9v11h14V9M10 13h4',
    'minus': 'M5 12h14',
    'pause': 'M8 5v14M16 5v14',
    'clock': 'M3 12a9 9 0 1 1 18 0 9 9 0 1 1-18 0M12 7v5l3 2',
})
