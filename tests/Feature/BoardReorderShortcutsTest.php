<?php

test('the keyboard script applies a Shift reorder of features and tasks once Shift is released', function () {
    $script = file_get_contents(public_path('js/shortcuts.js'));

    expect($script)
        ->toContain('function commitBoardReorder()')
        ->toContain("window.addEventListener('keyup', (e) => { if (e.key === 'Shift') commitBoardReorder(); });")
        ->toContain("window.addEventListener('blur', commitBoardReorder);")
        ->toContain('board-feature-reorder')
        ->toContain('board-task-reorder')
        ->toContain('kanban-feature-reorder')
        ->toContain('kanban-task-reorder');
});

test('the keyboard script moves the selected board and kanban item to the top or bottom with Shift and Home or End', function () {
    $script = file_get_contents(public_path('js/shortcuts.js'));

    expect($script)
        ->toContain("e.shiftKey && (e.key === 'Home' || e.key === 'End')")
        ->toContain("e.key === 'Home' ? 'start' : 'end'");
});

test('the shortcut help explains the deferred move and lists Shift and Home or End', function () {
    $script = file_get_contents(public_path('js/shortcuts.js'));

    expect($script)
        ->toContain('Move item (board/kanban), applied when Shift is released')
        ->toContain('Move item to the top / bottom');
});
