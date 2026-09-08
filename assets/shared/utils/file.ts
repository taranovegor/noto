export function formatFileSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

interface DownloadableFile {
  downloadUrl: string;
  originFilename: string;
  mimeType: string;
  size: number;
}

const MOBILE_QUERY = '(max-width: 768px)';
const SHARE_SIZE_LIMIT = 5 * 1024 * 1024;

function canShareFiles(): boolean {
  return (
    typeof navigator.share === 'function' &&
    typeof navigator.canShare === 'function' &&
    window.matchMedia(MOBILE_QUERY).matches
  );
}

export function willShareFiles(files: DownloadableFile[]): boolean {
  const totalSize = files.reduce((sum, file) => sum + file.size, 0);
  return canShareFiles() && totalSize <= SHARE_SIZE_LIMIT;
}

function downloadViaLink(files: DownloadableFile[]): void {
  for (const { downloadUrl } of files) {
    const iframe = document.createElement('iframe');
    iframe.style.display = 'none';
    iframe.src = downloadUrl;
    document.body.appendChild(iframe);
    setTimeout(() => document.body.removeChild(iframe), 2000);
  }
}

function fetchWithProgress(url: string, onProgress: (loaded: number) => void): Promise<Blob> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('GET', url);
    xhr.responseType = 'blob';

    xhr.onprogress = (e) => {
      if (e.lengthComputable) onProgress(e.loaded);
    };
    xhr.onload = () => {
      if (xhr.status >= 200 && xhr.status < 300) {
        resolve(xhr.response as Blob);
      } else {
        reject(new Error('Failed to download file'));
      }
    };
    xhr.onerror = () => reject(new Error('Failed to download file'));

    xhr.send();
  });
}

export async function shareOrDownloadFiles(
  files: DownloadableFile[],
  onProgress?: (loaded: number, total: number) => void,
): Promise<void> {
  if (!willShareFiles(files)) {
    downloadViaLink(files);
    return;
  }

  const totalSize = files.reduce((sum, file) => sum + file.size, 0);

  let shareFiles: File[];
  try {
    let loaded = 0;
    shareFiles = [];
    for (const file of files) {
      let fileLoaded = 0;
      const blob = await fetchWithProgress(file.downloadUrl, (bytes) => {
        loaded += bytes - fileLoaded;
        fileLoaded = bytes;
        onProgress?.(loaded, totalSize);
      });
      shareFiles.push(new File([blob], file.originFilename, { type: file.mimeType }));
    }
  } catch {
    downloadViaLink(files);
    return;
  }

  if (!navigator.canShare({ files: shareFiles })) {
    downloadViaLink(files);
    return;
  }

  try {
    await navigator.share({ files: shareFiles });
  } catch (err) {
    if (err instanceof Error && err.name === 'AbortError') return;
    downloadViaLink(files);
  }
}
