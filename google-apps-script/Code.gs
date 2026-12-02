/**
 * Mini Store — Google Apps Script Sheets Bridge
 *
 * Deploy as a Web App:
 *   Execute as: Me
 *   Who has access: Anyone
 *
 * Script Properties required:
 *   MINI_STORE_SPREADSHEET_ID = the destination Google Spreadsheet ID
 *   MINI_STORE_API_SECRET     = a long random secret (at least 32 characters)
 *   MINI_STORE_DRIVE_PUBLIC_FOLDER_ID  = public product-image folder ID
 *   MINI_STORE_DRIVE_PRIVATE_FOLDER_ID = private payment-slip folder ID
 *
 * The caller signs every request with HMAC-SHA256. Do not remove authentication.
 */

const MS = Object.freeze({
  SPREADSHEET_PROPERTY: 'MINI_STORE_SPREADSHEET_ID',
  SECRET_PROPERTY: 'MINI_STORE_API_SECRET',
  MAX_CLOCK_SKEW_SECONDS: 300,
  NONCE_TTL_SECONDS: 360,
  MAX_REQUEST_BYTES: 14000000,
  MAX_WRITE_CELLS: 50000
});

function jsonOutput_(data) {
  return ContentService.createTextOutput(JSON.stringify(data))
    .setMimeType(ContentService.MimeType.JSON);
}

function doGet() {
  return jsonOutput_({
    ok: true,
    service: 'Mini Store Google Sheets Bridge',
    status: 'online',
    authenticated: false,
    note: 'Send a signed POST request from the Mini Store backend.'
  });
}

function doPost(e) {
  try {
    if (!e || !e.postData || !e.postData.contents) {
      return jsonOutput_({ ok: false, message: 'Request body is required.' });
    }

    const raw = String(e.postData.contents);
    if (raw.length > MS.MAX_REQUEST_BYTES) {
      return jsonOutput_({ ok: false, message: 'Request is too large.' });
    }

    const envelope = JSON.parse(raw);
    const payloadText = String(envelope.payload || '');
    const suppliedSignature = String(envelope.signature || '');
    if (!payloadText || !suppliedSignature) {
      return jsonOutput_({ ok: false, message: 'Signed request is required.' });
    }

    const props = PropertiesService.getScriptProperties();
    const secret = String(props.getProperty(MS.SECRET_PROPERTY) || '');
    const configuredSpreadsheetId = String(props.getProperty(MS.SPREADSHEET_PROPERTY) || '');
    if (secret.length < 32 || !configuredSpreadsheetId) {
      return jsonOutput_({ ok: false, message: 'Apps Script is not configured. Set the required Script Properties.' });
    }

    const expectedSignature = toHex_(Utilities.computeHmacSha256Signature(payloadText, secret));
    if (!constantTimeEquals_(expectedSignature, suppliedSignature.toLowerCase())) {
      return jsonOutput_({ ok: false, message: 'Request signature is invalid.' });
    }

    const payload = JSON.parse(payloadText);
    const timestamp = Number(payload.timestamp || 0);
    const nonce = String(payload.nonce || '');
    if (!Number.isFinite(timestamp) || Math.abs(Math.floor(Date.now() / 1000) - timestamp) > MS.MAX_CLOCK_SKEW_SECONDS) {
      return jsonOutput_({ ok: false, message: 'Request timestamp has expired. Please retry.' });
    }
    if (!/^[a-f0-9]{32,80}$/i.test(nonce)) {
      return jsonOutput_({ ok: false, message: 'Request nonce is invalid.' });
    }
    if (String(payload.spreadsheetId || '') !== configuredSpreadsheetId) {
      return jsonOutput_({ ok: false, message: 'Spreadsheet ID does not match the configured database.' });
    }

    if (!claimNonce_(nonce)) {
      return jsonOutput_({ ok: false, message: 'Duplicate request detected. Please retry.' });
    }

    const result = dispatch_(payload.action, payload.data || {}, configuredSpreadsheetId);
    return jsonOutput_({ ok: true, data: result });
  } catch (error) {
    console.error('Mini Store bridge error: ' + (error && error.stack ? error.stack : error));
    return jsonOutput_({
      ok: false,
      message: safeErrorMessage_(error)
    });
  }
}

function dispatch_(action, data, spreadsheetId) {
  const spreadsheet = SpreadsheetApp.openById(spreadsheetId);

  switch (String(action || '')) {
    case 'ping': {
      const props = PropertiesService.getScriptProperties();
      const publicFolderId = String(props.getProperty('MINI_STORE_DRIVE_PUBLIC_FOLDER_ID') || '');
      const privateFolderId = String(props.getProperty('MINI_STORE_DRIVE_PRIVATE_FOLDER_ID') || '');
      let driveConfigured = false;
      let publicFolderName = '';
      let privateFolderName = '';
      if (publicFolderId && privateFolderId && publicFolderId !== privateFolderId) {
        try {
          publicFolderName = DriveApp.getFolderById(publicFolderId).getName();
          const privateFolder = DriveApp.getFolderById(privateFolderId);
          privateFolderName = privateFolder.getName();
          const privateAccess = privateFolder.getSharingAccess();
          driveConfigured = privateAccess !== DriveApp.Access.ANYONE && privateAccess !== DriveApp.Access.ANYONE_WITH_LINK;
        } catch (driveError) {
          driveConfigured = false;
        }
      }
      return {
        spreadsheetId: spreadsheet.getId(),
        spreadsheetName: spreadsheet.getName(),
        sheetCount: spreadsheet.getSheets().length,
        driveConfigured: driveConfigured,
        publicFolderName: publicFolderName,
        privateFolderName: privateFolderName
      };
    }

    case 'sheetTitles':
      return spreadsheet.getSheets().map(function(sheet) {
        return sheet.getName();
      });

    case 'batchUpdateSpreadsheet':
      return withScriptLock_(function() {
        const requests = Array.isArray(data.requests) ? data.requests : [];
        requests.forEach(function(request) {
          if (request && request.addSheet && request.addSheet.properties) {
            const title = String(request.addSheet.properties.title || '');
            validateSheetName_(title);
            if (!spreadsheet.getSheetByName(title)) spreadsheet.insertSheet(title);
          } else {
            throw new Error('Unsupported spreadsheet operation.');
          }
        });
        SpreadsheetApp.flush();
        return { updated: requests.length };
      });

    case 'rawValues':
      return readValues_(spreadsheet, String(data.sheet || ''), String(data.range || ''));

    case 'writeValues':
      return withScriptLock_(function() {
        const sheet = requireSheet_(spreadsheet, String(data.sheet || ''));
        const range = String(data.range || '');
        const values = normalizeRows_(data.rows);
        const cellCount = values.reduce(function(total, row) { return total + row.length; }, 0);
        if (cellCount > MS.MAX_WRITE_CELLS) throw new Error('Write operation is too large.');
        const start = parseStartCell_(range);
        sheet.getRange(start.row, start.col, values.length, values[0].length).setValues(values);
        SpreadsheetApp.flush();
        return { rowsWritten: values.length, columnsWritten: values[0].length };
      });

    case 'appendValues':
      return withScriptLock_(function() {
        const sheet = requireSheet_(spreadsheet, String(data.sheet || ''));
        const values = normalizeRows_(data.rows);
        const cellCount = values.reduce(function(total, row) { return total + row.length; }, 0);
        if (cellCount > MS.MAX_WRITE_CELLS) throw new Error('Append operation is too large.');
        const startRow = Math.max(sheet.getLastRow() + 1, 1);
        sheet.getRange(startRow, 1, values.length, values[0].length).setValues(values);
        SpreadsheetApp.flush();
        return { row: startRow, rowsWritten: values.length };
      });

    case 'updateById':
      return withScriptLock_(function() {
        return updateById_(spreadsheet, data);
      });

    case 'uploadDriveFile':
      return withScriptLock_(function() {
        return uploadDriveFile_(data);
      });

    case 'privateDriveFile':
      return readPrivateDriveFile_(data);

    default:
      throw new Error('Unknown operation.');
  }
}

function readValues_(spreadsheet, name, range) {
  const sheet = requireSheet_(spreadsheet, name);
  if (!range || range.length > 80) throw new Error('Invalid range.');
  let values;
  if (/^A:ZZ$/i.test(range)) {
    const lastRow = sheet.getLastRow();
    const lastCol = sheet.getLastColumn();
    if (!lastRow || !lastCol) return [];
    values = sheet.getRange(1, 1, lastRow, lastCol).getDisplayValues();
  } else {
    values = sheet.getRange(range).getDisplayValues();
  }
  return trimTrailingEmpty_(values);
}

function updateById_(spreadsheet, data) {
  const sheet = requireSheet_(spreadsheet, String(data.sheet || ''));
  const idColumn = String(data.idColumn || '');
  const id = String(data.id || '');
  const changes = data.changes && typeof data.changes === 'object' ? data.changes : {};
  if (!idColumn || !id) throw new Error('Update key is required.');

  const lastRow = sheet.getLastRow();
  const lastCol = sheet.getLastColumn();
  if (lastRow < 2 || lastCol < 1) return { updated: false };

  const values = sheet.getRange(1, 1, lastRow, lastCol).getDisplayValues();
  const headers = values[0].map(String);
  const idIndex = headers.indexOf(idColumn);
  if (idIndex < 0) throw new Error('Update key column does not exist.');

  for (let rowIndex = 1; rowIndex < values.length; rowIndex++) {
    if (String(values[rowIndex][idIndex] || '') !== id) continue;
    Object.keys(changes).forEach(function(key) {
      const columnIndex = headers.indexOf(key);
      if (columnIndex < 0 || key === idColumn) return;
      values[rowIndex][columnIndex] = serializeCell_(changes[key]);
    });
    const safeRow = values[rowIndex].map(serializeCell_);
    sheet.getRange(rowIndex + 1, 1, 1, lastCol).setValues([safeRow]);
    SpreadsheetApp.flush();
    return { updated: true, row: rowIndex + 1 };
  }
  return { updated: false };
}

function uploadDriveFile_(data) {
  const publicFolderId = String(PropertiesService.getScriptProperties().getProperty('MINI_STORE_DRIVE_PUBLIC_FOLDER_ID') || '');
  const privateFolderId = String(PropertiesService.getScriptProperties().getProperty('MINI_STORE_DRIVE_PRIVATE_FOLDER_ID') || '');
  if (!publicFolderId || !privateFolderId || publicFolderId === privateFolderId) {
    throw new Error('Set different public and private Drive folder IDs in Script Properties.');
  }
  const isPrivate = data.private === true;
  const folder = DriveApp.getFolderById(isPrivate ? privateFolderId : publicFolderId);
  if (isPrivate) {
    const access = folder.getSharingAccess();
    if (access === DriveApp.Access.ANYONE || access === DriveApp.Access.ANYONE_WITH_LINK) {
      throw new Error('Private Drive folder is publicly shared. Remove public sharing before uploading payment slips.');
    }
  }

  const name = String(data.name || 'upload');
  const mimeType = String(data.mimeType || '');
  const allowed = ['image/jpeg', 'image/png', 'image/webp'];
  if (allowed.indexOf(mimeType) === -1) throw new Error('Unsupported file type.');
  const base64 = String(data.base64 || '');
  if (!base64 || base64.length > 11500000) throw new Error('File is empty or too large.');
  const bytes = Utilities.base64Decode(base64);
  const blob = Utilities.newBlob(bytes, mimeType, name);
  const file = folder.createFile(blob);
  try {
    if (!isPrivate) file.setSharing(DriveApp.Access.ANYONE_WITH_LINK, DriveApp.Permission.VIEW);
  } catch (error) {
    try { file.setTrashed(true); } catch (cleanupError) {}
    throw new Error('Unable to enable public link sharing for product images. Check Google Workspace sharing policy.');
  }
  return {
    fileId: file.getId(),
    name: file.getName(),
    mimeType: file.getMimeType(),
    url: isPrivate ? '' : 'https://drive.google.com/uc?export=view&id=' + encodeURIComponent(file.getId())
  };
}

function readPrivateDriveFile_(data) {
  const privateFolderId = String(PropertiesService.getScriptProperties().getProperty('MINI_STORE_DRIVE_PRIVATE_FOLDER_ID') || '');
  const fileId = String(data.fileId || '');
  if (!privateFolderId || !fileId) throw new Error('Private Drive folder or file ID is missing.');
  const file = DriveApp.getFileById(fileId);
  let belongsToPrivateFolder = false;
  const parents = file.getParents();
  while (parents.hasNext()) {
    if (parents.next().getId() === privateFolderId) belongsToPrivateFolder = true;
  }
  if (!belongsToPrivateFolder) throw new Error('Private file does not belong to the configured private folder.');

  const access = file.getSharingAccess();
  if (access === DriveApp.Access.ANYONE || access === DriveApp.Access.ANYONE_WITH_LINK) {
    throw new Error('This file has public sharing enabled. Private file access was blocked.');
  }
  const blob = file.getBlob();
  return {
    name: file.getName(),
    mimeType: blob.getContentType() || file.getMimeType(),
    base64: Utilities.base64Encode(blob.getBytes())
  };
}

function normalizeRows_(input) {
  if (!Array.isArray(input) || input.length === 0 || !Array.isArray(input[0]) || input[0].length === 0) {
    throw new Error('A non-empty two-dimensional values array is required.');
  }
  const width = input[0].length;
  return input.map(function(row) {
    if (!Array.isArray(row) || row.length !== width) throw new Error('All rows must have the same number of columns.');
    return row.map(serializeCell_);
  });
}

function serializeCell_(value) {
  if (value === null || value === undefined) return '';
  if (typeof value === 'object') return JSON.stringify(value);
  if (typeof value === 'string' && value.startsWith('=')) return "'" + value;
  return value;
}

function requireSheet_(spreadsheet, name) {
  validateSheetName_(name);
  const sheet = spreadsheet.getSheetByName(name);
  if (!sheet) throw new Error('Sheet not found: ' + name);
  return sheet;
}

function validateSheetName_(name) {
  const forbidden = ['/', '\\', '?', '*', '[', ']', ':'];
  if (!name || name.length > 100 || forbidden.some(function(character) { return name.indexOf(character) !== -1; })) {
    throw new Error('Invalid sheet name.');
  }
}

function parseStartCell_(range) {
  const match = /^[$]?([A-Z]{1,3})[$]?([0-9]+)(?::.*)?$/i.exec(String(range));
  if (!match) throw new Error('Invalid starting cell range.');
  let col = 0;
  const letters = match[1].toUpperCase();
  for (let i = 0; i < letters.length; i++) col = col * 26 + letters.charCodeAt(i) - 64;
  const row = Number(match[2]);
  if (!Number.isSafeInteger(row) || row < 1) throw new Error('Invalid starting row.');
  return { row: row, col: col };
}
function trimTrailingEmpty_(values) {
  values.forEach(function(row) {
    while (row.length && row[row.length - 1] === '') row.pop();
  });
  while (values.length && values[values.length - 1].length === 0) values.pop();
  return values;
}

function claimNonce_(nonce) {
  const lock = LockService.getScriptLock();
  lock.waitLock(10000);
  try {
    const cache = CacheService.getScriptCache();
    const key = 'mini_store_nonce_' + nonce;
    if (cache.get(key)) return false;
    cache.put(key, '1', MS.NONCE_TTL_SECONDS);
    return true;
  } finally {
    lock.releaseLock();
  }
}

function withScriptLock_(callback) {
  const lock = LockService.getScriptLock();
  lock.waitLock(20000);
  try {
    return callback();
  } finally {
    lock.releaseLock();
  }
}

function constantTimeEquals_(left, right) {
  if (left.length !== right.length) return false;
  let mismatch = 0;
  for (let i = 0; i < left.length; i++) mismatch |= left.charCodeAt(i) ^ right.charCodeAt(i);
  return mismatch === 0;
}

function toHex_(bytes) {
  return bytes.map(function(byte) {
    const value = (byte + 256) % 256;
    return ('0' + value.toString(16)).slice(-2);
  }).join('');
}

function safeErrorMessage_(error) {
  const message = String(error && error.message ? error.message : 'Unexpected error.');
  return message.slice(0, 500);
}

/**
 * Run once from the Apps Script editor to create a strong API secret.
 * The function saves the generated value into Script Properties and prints
 * it once in the execution log so it can be copied into Vercel Environment Variables.
 */
function generateMiniStoreApiSecret() {
  const secret = Utilities.getUuid().replace(/-/g, '') + Utilities.getUuid().replace(/-/g, '');
  PropertiesService.getScriptProperties().setProperty(MS.SECRET_PROPERTY, secret);
  Logger.log('MINI_STORE_API_SECRET=' + secret);
  return secret;
}

/**
 * Run after setting both Script Properties to authorize and test access.
 */
function testMiniStoreDatabase() {
  const props = PropertiesService.getScriptProperties();
  const id = String(props.getProperty(MS.SPREADSHEET_PROPERTY) || '');
  const secret = String(props.getProperty(MS.SECRET_PROPERTY) || '');
  if (!id) throw new Error('Set Script Property MINI_STORE_SPREADSHEET_ID first.');
  if (secret.length < 32) throw new Error('Set Script Property MINI_STORE_API_SECRET to a random secret of at least 32 characters.');
  const spreadsheet = SpreadsheetApp.openById(id);
  const publicFolderId = String(props.getProperty('MINI_STORE_DRIVE_PUBLIC_FOLDER_ID') || '');
  const privateFolderId = String(props.getProperty('MINI_STORE_DRIVE_PRIVATE_FOLDER_ID') || '');
  if (!publicFolderId || !privateFolderId || publicFolderId === privateFolderId) {
    throw new Error('Set different MINI_STORE_DRIVE_PUBLIC_FOLDER_ID and MINI_STORE_DRIVE_PRIVATE_FOLDER_ID Script Properties.');
  }
  const publicFolder = DriveApp.getFolderById(publicFolderId);
  const privateFolder = DriveApp.getFolderById(privateFolderId);
  const privateAccess = privateFolder.getSharingAccess();
  if (privateAccess === DriveApp.Access.ANYONE || privateAccess === DriveApp.Access.ANYONE_WITH_LINK) {
    throw new Error('Private Drive folder must not be publicly shared.');
  }

  const publicProbe = publicFolder.createFile(Utilities.newBlob('Mini Store permission check', 'text/plain', '.mini-store-public-probe.txt'));
  try {
    publicProbe.setSharing(DriveApp.Access.ANYONE_WITH_LINK, DriveApp.Permission.VIEW);
  } finally {
    publicProbe.setTrashed(true);
  }
  const privateProbe = privateFolder.createFile(Utilities.newBlob('Mini Store private permission check', 'text/plain', '.mini-store-private-probe.txt'));
  privateProbe.setTrashed(true);

  Logger.log('Connected to spreadsheet: ' + spreadsheet.getName() + ' (' + spreadsheet.getId() + ')');
  Logger.log('Sheets: ' + spreadsheet.getSheets().length);
  Logger.log('Public assets folder: ' + publicFolder.getName() + ' (public link sharing allowed)');
  Logger.log('Private slips folder: ' + privateFolder.getName() + ' (not public)');
  return true;
}
