import type {
    StudioBlock,
    StudioPage,
    StudioPatchOp,
    StudioSection,
} from '../types';

function cloneJson<T>(value: T): T {
    return JSON.parse(JSON.stringify(value)) as T;
}

function resolveContainer(
    section: StudioSection,
    parentPath?: string[],
): StudioSection | StudioBlock | null {
    let cursor: StudioSection | StudioBlock = section;

    for (const ancestorId of parentPath ?? []) {
        const nextBlock = cursor.blocks?.[ancestorId];

        if (!nextBlock) {
            return null;
        }

        cursor = nextBlock;
    }

    return cursor;
}

function setNestedValue(
    root: Record<string, unknown>,
    segments: string[],
    value: unknown,
    unsetOnNull = false,
): void {
    let cursor: Record<string, unknown> = root;

    for (let i = 0; i < segments.length - 1; i++) {
        const key = segments[i];

        if (!key) {
            return;
        }

        const next = cursor[key];

        if (typeof next !== 'object' || next === null || Array.isArray(next)) {
            cursor[key] = {};
        }

        cursor = cursor[key] as Record<string, unknown>;
    }

    const leaf = segments[segments.length - 1];

    if (!leaf) {
        return;
    }

    if (unsetOnNull && value === null) {
        delete cursor[leaf];
    } else {
        cursor[leaf] = value;
    }
}

export function applyOpsOptimistically(
    page: StudioPage,
    ops: StudioPatchOp[],
): StudioPage {
    const next = cloneJson(page);

    for (const op of ops) {
        if (op.op === 'replace_all') {
            return cloneJson(op.page);
        }

        if (op.op === 'set') {
            const segments = op.path.split('/').filter(Boolean);
            setNestedValue(
                next as unknown as Record<string, unknown>,
                segments,
                op.value,
                Boolean(op.unset_on_null),
            );
            continue;
        }

        if (op.op === 'add_section') {
            const id =
                op.id ?? `sec_${Math.random().toString(36).slice(2, 10)}`;
            next.sections[id] = {
                type: op.type,
                ...(op.disabled ? { disabled: true } : {}),
                settings: op.settings ? { ...op.settings } : {},
                ...(op.blocks ? { blocks: cloneJson(op.blocks) } : {}),
                ...(op.block_order ? { block_order: [...op.block_order] } : {}),
            };

            if (!next.order.includes(id)) {
                if (typeof op.index === 'number') {
                    next.order.splice(
                        Math.max(0, Math.min(op.index, next.order.length)),
                        0,
                        id,
                    );
                } else if (op.after) {
                    const afterIdx = next.order.indexOf(op.after);
                    next.order.splice(
                        afterIdx === -1 ? next.order.length : afterIdx + 1,
                        0,
                        id,
                    );
                } else {
                    next.order.push(id);
                }
            }
            continue;
        }

        if (op.op === 'add_block') {
            const section = next.sections[op.section];

            if (!section) {
                continue;
            }

            const container = resolveContainer(section, op.parent_path);

            if (!container) {
                continue;
            }

            if (!container.blocks) {
                container.blocks = {};
            }

            if (!container.block_order) {
                container.block_order = [];
            }

            const id = op.id ?? `b_${Math.random().toString(36).slice(2, 10)}`;
            container.blocks[id] = {
                type: op.type,
                ...(op.disabled ? { disabled: true } : {}),
                ...(op.static ? { static: true } : {}),
                settings: op.settings ? { ...op.settings } : {},
                ...(op.blocks ? { blocks: cloneJson(op.blocks) } : {}),
                ...(op.block_order
                    ? { block_order: [...op.block_order] }
                    : {}),
            };

            if (!container.block_order.includes(id)) {
                if (typeof op.index === 'number') {
                    container.block_order.splice(
                        Math.max(
                            0,
                            Math.min(op.index, container.block_order.length),
                        ),
                        0,
                        id,
                    );
                } else if (op.after) {
                    const afterIdx = container.block_order.indexOf(op.after);
                    container.block_order.splice(
                        afterIdx === -1
                            ? container.block_order.length
                            : afterIdx + 1,
                        0,
                        id,
                    );
                } else {
                    container.block_order.push(id);
                }
            }
            continue;
        }

        if (op.op === 'move') {
            if (op.block) {
                const section = next.sections[op.section];
                const container = section
                    ? resolveContainer(section, op.parent_path)
                    : null;

                if (!container?.block_order) {
                    continue;
                }

                container.block_order = container.block_order.filter(
                    (id) => id !== op.block,
                );

                if (typeof op.index === 'number') {
                    container.block_order.splice(
                        Math.max(
                            0,
                            Math.min(op.index, container.block_order.length),
                        ),
                        0,
                        op.block,
                    );
                } else if (op.after) {
                    const afterIdx = container.block_order.indexOf(op.after);
                    container.block_order.splice(
                        afterIdx === -1
                            ? container.block_order.length
                            : afterIdx + 1,
                        0,
                        op.block,
                    );
                } else {
                    container.block_order.push(op.block);
                }
            } else {
                next.order = next.order.filter((id) => id !== op.section);

                if (typeof op.index === 'number') {
                    next.order.splice(
                        Math.max(0, Math.min(op.index, next.order.length)),
                        0,
                        op.section,
                    );
                } else if (op.after) {
                    const afterIdx = next.order.indexOf(op.after);
                    next.order.splice(
                        afterIdx === -1 ? next.order.length : afterIdx + 1,
                        0,
                        op.section,
                    );
                } else {
                    next.order.push(op.section);
                }
            }
            continue;
        }

        if (op.op === 'remove') {
            if (op.block) {
                const section = next.sections[op.section];
                const container = section
                    ? resolveContainer(section, op.parent_path)
                    : null;

                if (container?.blocks) {
                    delete container.blocks[op.block];
                }

                if (container?.block_order) {
                    container.block_order = container.block_order.filter(
                        (id) => id !== op.block,
                    );
                }
            } else {
                delete next.sections[op.section];
                next.order = next.order.filter((id) => id !== op.section);
            }
            continue;
        }

        if (op.op === 'toggle_disabled') {
            const section = next.sections[op.section];

            if (!section) {
                continue;
            }

            if (op.block) {
                const container = resolveContainer(section, op.parent_path);

                if (container?.blocks?.[op.block]) {
                    container.blocks[op.block].disabled = op.disabled;
                }
            } else {
                section.disabled = op.disabled;
            }
        }
    }

    return next;
}

/**
 * Filter pending patch operations so they can be safely rebased onto a newer
 * server page after a 409 version conflict without failing on deleted or duplicate IDs.
 */
export function filterRebaseableOps(
    serverPage: StudioPage,
    ops: StudioPatchOp[],
): StudioPatchOp[] {
    const out: StudioPatchOp[] = [];

    for (const op of ops) {
        if (op.op === 'add_block') {
            const sec = serverPage.sections[op.section];

            if (!sec) {
                continue;
            }

            if (op.id && sec.blocks?.[op.id]) {
                out.push({
                    op: 'set',
                    path: `/sections/${op.section}/blocks/${op.id}/settings`,
                    value: op.settings ?? {},
                });
            } else {
                const validAfter =
                    op.after && sec.block_order?.includes(op.after)
                        ? op.after
                        : undefined;
                out.push({ ...op, after: validAfter });
            }
            continue;
        }

        if (op.op === 'remove' && op.block) {
            if (serverPage.sections[op.section]?.blocks?.[op.block]) {
                out.push(op);
            }
            continue;
        }

        if (op.op === 'set' && op.path.startsWith('/sections/')) {
            const parts = op.path.split('/').filter(Boolean);
            const sid = parts[1];
            const sub = parts[2];
            const bid = parts[3];

            if (sid && !serverPage.sections[sid]) {
                continue;
            }

            if (
                sid &&
                sub === 'blocks' &&
                bid &&
                parts.length > 4 &&
                !serverPage.sections[sid]?.blocks?.[bid]
            ) {
                continue;
            }
        }

        out.push(op);
    }

    return out;
}
