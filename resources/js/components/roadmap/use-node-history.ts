import type { FormDataConvertible } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { useState } from 'react';

export type HistoryAction = {
    method: 'post' | 'patch' | 'delete';
    url: string;
    data?: Record<string, FormDataConvertible>;
};

export type HistoryEntry = {
    label: string;
    undo: () => Promise<boolean>;
    redo: () => Promise<boolean>;
};

const HISTORY_LIMIT = 50;

/**
 * Send one client action and resolve with whether it succeeded.
 */
export function perform(action: HistoryAction): Promise<boolean> {
    return new Promise((resolve) => {
        const options = {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => resolve(true),
            onError: () => resolve(false),
        };

        switch (action.method) {
            case 'post':
                router.post(action.url, action.data ?? {}, options);
                break;
            case 'patch':
                router.patch(action.url, action.data ?? {}, options);
                break;
            case 'delete':
                router.delete(action.url, options);
                break;
        }
    });
}

/**
 * Keep a bounded undo/redo stack of inverse server operations.
 *
 * History is per page visit and resets on reload; the server remains the
 * single source of truth for every step.
 */
export function useNodeHistory() {
    const [undoStack, setUndoStack] = useState<HistoryEntry[]>([]);
    const [redoStack, setRedoStack] = useState<HistoryEntry[]>([]);
    const [busy, setBusy] = useState(false);

    const push = (entry: HistoryEntry) => {
        setUndoStack((stack) => [...stack, entry].slice(-HISTORY_LIMIT));
        setRedoStack([]);
    };

    const undo = async () => {
        const entry = undoStack[undoStack.length - 1];

        if (entry === undefined || busy) {
            return;
        }

        setBusy(true);

        if (await entry.undo()) {
            setUndoStack((stack) => stack.slice(0, -1));
            setRedoStack((stack) => [...stack, entry].slice(-HISTORY_LIMIT));
        }

        setBusy(false);
    };

    const redo = async () => {
        const entry = redoStack[redoStack.length - 1];

        if (entry === undefined || busy) {
            return;
        }

        setBusy(true);

        if (await entry.redo()) {
            setRedoStack((stack) => stack.slice(0, -1));
            setUndoStack((stack) => [...stack, entry].slice(-HISTORY_LIMIT));
        }

        setBusy(false);
    };

    return {
        push,
        undo,
        redo,
        busy,
        canUndo: undoStack.length > 0,
        canRedo: redoStack.length > 0,
        undoLabel: undoStack[undoStack.length - 1]?.label ?? null,
        redoLabel: redoStack[redoStack.length - 1]?.label ?? null,
    };
}
