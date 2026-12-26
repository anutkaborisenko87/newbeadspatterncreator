function selectionBounds(start, end, cellSize) {
    return {
        left: Math.min(start.x, end.x),
        top: Math.min(start.y, end.y),
        width: Math.abs(start.x - end.x) + cellSize,
        height: Math.abs(start.y - end.y) + cellSize,
    };
}

export function copyCells(drawnCells, start, end, cellSize) {
    const {left, top, width, height} = selectionBounds(start, end, cellSize);
    const cells = {};

    for (const [key, color] of Object.entries(drawnCells)) {
        const [x, y] = key.split(",").map(Number);
        if (x >= left && x < left + width && y >= top && y < top + height) {
            cells[`${x - left},${y - top}`] = color;
        }
    }

    return { cells, width, height };
}

export function removeSelectedCells(drawnCells, start, end, cellSize) {
    const {left, top, width, height} = selectionBounds(start, end, cellSize);
    let nextCells = drawnCells;

    for (const key of Object.keys(drawnCells)) {
        const [x, y] = key.split(",").map(Number);
        if (x >= left && x < left + width && y >= top && y < top + height) {
            if (nextCells === drawnCells) nextCells = {...drawnCells};
            delete nextCells[key];
        }
    }

    return nextCells;
}

export function pasteCells(drawnCells, clipboard, start, fromRight, cellSize, margin, gridWidth, gridHeight) {
    const { cells, width, height } = clipboard;
    const left = fromRight ? start.x - width + cellSize : start.x;
    const top = fromRight ? start.y - height + cellSize : start.y;
    const nextCells = { ...drawnCells };

    for (let y = Math.max(top, margin); y < Math.min(top + height, margin + gridHeight); y += cellSize) {
        for (let x = Math.max(left, margin); x < Math.min(left + width, margin + gridWidth); x += cellSize) {
            const color = cells[`${x - left},${y - top}`];
            const key = `${x},${y}`;
            if (color === undefined) {
                delete nextCells[key];
            } else {
                nextCells[key] = color;
            }
        }
    }

    return nextCells;
}
