export const maxImportCells = 65_536;

export function underlayRect(image, width, height, {scale, offsetX, offsetY}) {
    const fit = Math.min(width / image.naturalWidth, height / image.naturalHeight) * scale / 100;
    const imageWidth = image.naturalWidth * fit;
    const imageHeight = image.naturalHeight * fit;
    return {
        x: (width - imageWidth) / 2 + width * offsetX / 200,
        y: (height - imageHeight) / 2 + height * offsetY / 200,
        width: imageWidth,
        height: imageHeight,
    };
}

const colorKey = (red, green, blue) => (red >> 4) * 256 + (green >> 4) * 16 + (blue >> 4);
const colorHex = (rgb) => '#' + rgb.map(value => value.toString(16).padStart(2, '0')).join('');

function paletteFor(colors) {
    const groups = [colors];
    while (groups.length < 24) {
        let widest = 0;
        let selected = -1;
        let channel = 0;
        groups.forEach((group, index) => {
            for (let axis = 0; axis < 3; axis++) {
                const values = group.map(color => color.rgb[axis]);
                const range = Math.max(...values) - Math.min(...values);
                if (range > widest) {
                    widest = range;
                    selected = index;
                    channel = axis;
                }
            }
        });
        if (selected === -1) break;

        const group = groups[selected].sort((a, b) => a.rgb[channel] - b.rgb[channel]);
        const middle = Math.ceil(group.length / 2);
        groups.splice(selected, 1, group.slice(0, middle), group.slice(middle));
    }

    return groups.map(group => {
        const count = group.reduce((sum, color) => sum + color.count, 0);
        const rgb = [0, 1, 2].map(axis => Math.round(group.reduce(
            (sum, color) => sum + color.rgb[axis] * color.count, 0
        ) / count));
        return {rgb, hex: colorHex(rgb)};
    });
}

export function imageToCells(underlay, {gridWidth, gridHeight, cellSize, margin}) {
    const columns = gridWidth / cellSize;
    const rows = gridHeight / cellSize;
    const sample = document.createElement('canvas');
    sample.width = columns;
    sample.height = rows;
    const context = sample.getContext('2d');
    const {x, y, width, height} = underlayRect(underlay.image, columns, rows, underlay);
    context.imageSmoothingQuality = 'high';
    context.drawImage(underlay.image, x, y, width, height);
    const {data} = context.getImageData(0, 0, columns, rows);
    const colors = new Map();
    const samples = new Map();
    for (let index = 0; index < data.length; index += 4) {
        if (data[index + 3] < 128) continue;
        const rgb = [data[index], data[index + 1], data[index + 2]];
        const key = colorKey(...rgb);
        const color = colors.get(key) ?? {count: 0, sums: [0, 0, 0]};
        color.count++;
        rgb.forEach((value, axis) => { color.sums[axis] += value; });
        colors.set(key, color);
        samples.set(index / 4, key);
    }
    if (!samples.size) return {};

    const buckets = Array.from(colors, ([key, {count, sums}]) => ({
        key, count, rgb: sums.map(sum => Math.round(sum / count)),
    }));
    const palette = paletteFor(buckets);
    const matches = new Map(buckets.map(({key, rgb}) => {
        let closest;
        let distance = Infinity;
        for (const color of palette) {
            const candidate = rgb.reduce((sum, value, axis) => sum + (value - color.rgb[axis]) ** 2, 0);
            if (candidate < distance) {
                closest = color.hex;
                distance = candidate;
            }
        }
        return [key, closest];
    }));
    return Object.fromEntries(Array.from(samples, ([index, key]) => [
        `${margin + index % columns * cellSize},${margin + Math.floor(index / columns) * cellSize}`,
        matches.get(key),
    ]));
}
