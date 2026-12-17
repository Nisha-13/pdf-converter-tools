/**
 * Simple browser download — works with IDM (same as Merge/Split/Compress).
 */
function downloadBlob(blob, filename) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename || 'download';
    a.style.display = 'none';
    document.body.appendChild(a);
    a.click();
    setTimeout(function () {
        a.remove();
        URL.revokeObjectURL(url);
    }, 1000);
}

async function downloadServerFile(url, filename) {
    const res = await fetch(url, { credentials: 'same-origin' });
    if (!res.ok) {
        throw new Error('File could not be downloaded.');
    }
    const blob = await res.blob();
    if (!blob || blob.size < 22) {
        throw new Error('Downloaded file is empty or invalid.');
    }
    downloadBlob(blob, filename || 'download');
}
