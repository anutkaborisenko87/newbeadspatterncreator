import {usePage} from '@inertiajs/react';
import {useEffect, useRef, useState} from 'react';
import {useDispatch, useSelector} from 'react-redux';
import {importCells} from '../store/gridSlice.js';
import {imageToCells, maxImportCells} from '../utils/imageUnderlay.js';

export function useImageUnderlay(version) {
    const [selection, setSelection] = useState(null);
    const [loaded, setLoaded] = useState(null);
    const [failure, setFailure] = useState(null);
    const current = selection?.version === version ? selection : null;

    useEffect(() => {
        if (!current) return;
        const {file} = current;
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 10 * 1024 * 1024) {
            setFailure({selection: current, key: 'invalid_file'});
            return;
        }

        const url = URL.createObjectURL(file);
        const image = new Image();
        image.onload = () => setLoaded({selection: current, image, scale: 100, offsetX: 0, offsetY: 0, visible: true});
        image.onerror = () => setFailure({selection: current, key: 'invalid_file'});
        image.src = url;

        return () => {
            image.onload = null;
            image.onerror = null;
            URL.revokeObjectURL(url);
        };
    }, [current]);

    const underlay = current && loaded?.selection === current ? loaded : null;
    return {
        underlay,
        loading: Boolean(current && !underlay && failure?.selection !== current),
        error: failure?.selection === current ? failure.key : null,
        select: file => {
            setFailure(null);
            setLoaded(null);
            setSelection(file ? {file, version} : null);
        },
        change: changes => {
            setFailure(null);
            setLoaded(previous => previous ? {...previous, ...changes} : null);
        },
        fail: key => setFailure({selection: current, key}),
    };
}

export function EditorImageUnderlay({reference, disabled}) {
    const {editor_image_underlay: labels} = usePage().props;
    const dispatch = useDispatch();
    const fileInput = useRef(null);
    const grid = useSelector(state => state.grid);
    const {gridWidth, gridHeight, cellSize} = grid;
    const {underlay, error, loading, change, select, fail} = reference;
    const cellCount = (gridWidth / cellSize) * (gridHeight / cellSize);
    const canConvert = cellCount > 0 && cellCount <= maxImportCells;

    const convert = () => {
        if (!underlay || !canConvert) return;
        try {
            const cells = imageToCells(underlay, grid);
            if (Object.keys(cells).length === 0) {
                fail('empty');
                return;
            }
            dispatch(importCells(cells));
            change({visible: false});
        } catch {
            fail('conversion_error');
        }
    };

    return (
        <details className="editor-image-controls">
            <summary>{labels.title}</summary>
            <fieldset disabled={disabled}>
                <label>
                    {labels.file}
                    <input ref={fileInput} type="file" accept="image/jpeg,image/png,image/webp" onChange={event => {
                        const file = event.currentTarget.files[0];
                        if (file) select(file);
                    }} />
                </label>
                {loading && <p role="status">{labels.loading}</p>}
                {underlay && <>
                    <div className="editor-image-adjustments">
                        {[
                            ['scale', labels.scale, 25, 300],
                            ['offsetX', labels.horizontal, -100, 100],
                            ['offsetY', labels.vertical, -100, 100],
                        ].map(([key, label, min, max]) => (
                            <label key={key}>
                                <span>{label} <output>{underlay[key]}%</output></span>
                                <input type="range" min={min} max={max} value={underlay[key]}
                                       onChange={event => change({[key]: Number(event.target.value), visible: true})} />
                            </label>
                        ))}
                    </div>
                    <label className="editor-image-visibility">
                        <input type="checkbox" checked={underlay.visible}
                               onChange={event => change({visible: event.target.checked})} />
                        {labels.visible}
                    </label>
                    <div className="editor-image-actions">
                        <button type="button" onClick={convert} disabled={!canConvert}>{labels.convert}</button>
                        <button type="button" onClick={() => {
                            fileInput.current.value = '';
                            select(null);
                        }}>{labels.remove}</button>
                    </div>
                    {!canConvert && <p>{labels.grid_limit}</p>}
                </>}
                {error && <p role="alert">{labels[error]}</p>}
            </fieldset>
        </details>
    );
}
