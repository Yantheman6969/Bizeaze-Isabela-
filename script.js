document.addEventListener('DOMContentLoaded', () => {
  const applicationForm = document.querySelector('#application-form');
  const loginForm = document.querySelector('#login-form');
  const signupForm = document.querySelector('#signup-form');
  const dashboardRoot = document.querySelector('[data-dashboard]');
  const adminRoot = document.querySelector('[data-admin-panel]');
  const adminSearchInput = document.querySelector('[data-admin-search]');

  const userStorageKey = 'isabela-bplo-users';
  const currentUserKey = 'isabela-bplo-current-user';
  const permitsStorageKey = 'isabela-bplo-permits';
  const applicationsStorageKey = 'isabela-bplo-applications';
  const trackedLocationsStorageKey = 'isabela-bplo-tracked-locations';
  const locationForm = document.querySelector('[data-location-search-form]');

  const parseNumericInput = (value) => {
    if (value === null || value === undefined) {
      return null;
    }

    const stringValue = String(value).trim();
    if (!stringValue) {
      return null;
    }

    const normalized = stringValue
      .replace(/,/g, '.')
      .replace(/[^0-9.\-]/g, '');

    if (!normalized) {
      return null;
    }

    const numberValue = Number(normalized);
    return Number.isNaN(numberValue) ? null : numberValue;
  };

  let adminSearchTerm = '';
  let locationMap = null;
  let locationLayerGroup = null;

  if (adminSearchInput) {
    adminSearchInput.addEventListener('input', (event) => {
      adminSearchTerm = event.target.value.trim().toLowerCase();
      renderAdminDashboard();
    });
  }

  const saveUsers = (users) => {
    localStorage.setItem(userStorageKey, JSON.stringify(users));
  };

  const getUsers = () => {
    try {
      return JSON.parse(localStorage.getItem(userStorageKey)) || [];
    } catch (error) {
      return [];
    }
  };

  const getCurrentUser = () => {
    try {
      return JSON.parse(localStorage.getItem(currentUserKey));
    } catch (error) {
      return null;
    }
  };

  const setCurrentUser = (user) => {
    localStorage.setItem(currentUserKey, JSON.stringify(user));
  };

  const clearCurrentUser = () => {
    localStorage.removeItem(currentUserKey);
  };

  const logoutUser = () => {
    clearCurrentUser();
    window.location.href = 'login.html';
  };

  document.addEventListener('click', (event) => {
    const logoutButton = event.target.closest('[data-logout]');

    if (!logoutButton) {
      return;
    }

    event.preventDefault();
    logoutUser();
  });

  const updateSiteNav = () => {
    const currentUser = getCurrentUser();
    const navLinks = document.querySelector('.nav-links');

    if (!navLinks) {
      return;
    }

    const loginLink = navLinks.querySelector('a[href="login.html"]');
    const logoutButton = navLinks.querySelector('[data-logout]');

    if (currentUser) {
      if (loginLink) {
        loginLink.textContent = currentUser.role === 'admin' ? 'Admin Dashboard' : 'Dashboard';
        loginLink.href = currentUser.role === 'admin' ? 'admin.html' : 'dashboard.html';
      }

      if (!logoutButton) {
        const newLogout = document.createElement('button');
        newLogout.type = 'button';
        newLogout.className = 'secondary';
        newLogout.dataset.logout = '';
        newLogout.textContent = 'Log Out';
        newLogout.addEventListener('click', (event) => {
          event.preventDefault();
          logoutUser();
        });
        navLinks.appendChild(newLogout);
      }

      if (window.location.pathname.endsWith('login.html')) {
        window.location.href = currentUser.role === 'admin' ? 'admin.html' : 'dashboard.html';
      }
    } else {
      if (loginLink) {
        loginLink.textContent = 'Login';
        loginLink.href = 'login.html';
      }

      if (logoutButton) {
        logoutButton.remove();
      }
    }
  };

  const getPermits = () => {
    try {
      return JSON.parse(localStorage.getItem(permitsStorageKey)) || [];
    } catch (error) {
      return [];
    }
  };

  const savePermits = (permits) => {
    localStorage.setItem(permitsStorageKey, JSON.stringify(permits));
  };

  const getApplications = () => {
    try {
      return JSON.parse(localStorage.getItem(applicationsStorageKey)) || [];
    } catch (error) {
      return [];
    }
  };

  const saveApplications = (applications) => {
    localStorage.setItem(applicationsStorageKey, JSON.stringify(applications));
  };

  const getTrackedLocations = () => {
    try {
      return JSON.parse(localStorage.getItem(trackedLocationsStorageKey)) || [];
    } catch (error) {
      return [];
    }
  };

  const saveTrackedLocations = (locations) => {
    localStorage.setItem(trackedLocationsStorageKey, JSON.stringify(locations));
  };

  const escapeHtml = (value) => String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');

  const readFilesAsDataUrl = async (files = []) => {
    const fileItems = Array.from(files || []);

    if (fileItems.length === 0) {
      return [];
    }

    return Promise.all(fileItems.map((file) => new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve({
        name: file.name,
        type: file.type,
        size: file.size,
        dataUrl: typeof reader.result === 'string' ? reader.result : '',
      });
      reader.onerror = () => reject(new Error(`Unable to read ${file.name}`));
      reader.readAsDataURL(file);
    })));
  };

  const buildAttachmentMarkup = (attachments = []) => {
    if (!attachments || attachments.length === 0) {
      return '<p>No files attached.</p>';
    }

    return `
      <div style="margin-top: 8px;">
        <strong>Attached files</strong>
        ${attachments.map((attachment) => {
          const preview = attachment.type?.startsWith('image/')
            ? `<img src="${attachment.dataUrl}" alt="${escapeHtml(attachment.name)}" style="max-width: 100%; max-height: 140px; border-radius: 8px; margin-top: 6px;" />`
            : '';

          return `
            <div style="margin-top: 8px; border-top: 1px solid #dbe4ee; padding-top: 8px;">
              <p style="margin: 0 0 4px;">${escapeHtml(attachment.name)}</p>
              <a href="${attachment.dataUrl}" target="_blank" rel="noopener noreferrer">Open file</a>
              ${preview}
            </div>
          `;
        }).join('')}
      </div>
    `;
  };

  const parseCoordinates = (value) => {
    if (!value || value === 'Not provided' || value === 'N/A') {
      return null;
    }

    if (Array.isArray(value) && value.length >= 2) {
      const [lat, lng] = value;
      const parsedLat = Number(lat);
      const parsedLng = Number(lng);
      if (!Number.isNaN(parsedLat) && !Number.isNaN(parsedLng)) {
        return [parsedLat, parsedLng];
      }
    }

    if (value && typeof value === 'object') {
      const lat = Number(value.lat ?? value.latitude ?? value.y);
      const lng = Number(value.lng ?? value.lon ?? value.longitude ?? value.x);
      if (!Number.isNaN(lat) && !Number.isNaN(lng)) {
        return [lat, lng];
      }
    }

    const cleaned = String(value).trim();
    const latMatch = cleaned.match(/lat(?:itude)?\s*[:=]\s*(-?\d+(?:\.\d+)?)/i);
    const lngMatch = cleaned.match(/lon(?:gitude)?\s*[:=]\s*(-?\d+(?:\.\d+)?)/i);

    if (latMatch && lngMatch) {
      return [Number(latMatch[1]), Number(lngMatch[1])];
    }

    const normalized = cleaned
      .replace(/\s+/g, '')
      .replace(/;/g, ',')
      .replace(/\(|\)/g, '');
    const candidates = normalized
      .split(',')
      .map((item) => parseFloat(item.trim()))
      .filter((item) => !Number.isNaN(item));

    if (candidates.length < 2) {
      return null;
    }

    const [first, second] = candidates;
    const lat = Number(first);
    const lng = Number(second);

    if (Math.abs(lat) > 90 || Math.abs(lng) > 180) {
      return null;
    }

    return [lat, lng];
  };

  const getDefaultMapCenter = () => [10.6969, 122.5584];

  const updateTrackedLocation = (id, updates) => {
    const currentUser = getCurrentUser();
    if (!currentUser || currentUser.role !== 'admin') {
      showMessage('Only admin users can update tracked locations.');
      return;
    }

    const trackedLocations = getTrackedLocations();
    const targetLocation = trackedLocations.find((location) => location.id === id);

    if (!targetLocation) {
      return;
    }

    Object.assign(targetLocation, updates);
    saveTrackedLocations(trackedLocations);
    renderLocationList(getApplications());
  };

  const removeTrackedLocation = (id) => {
    const currentUser = getCurrentUser();
    if (!currentUser || currentUser.role !== 'admin') {
      showMessage('Only admin users can remove tracked locations.');
      return;
    }

    const trackedLocations = getTrackedLocations().filter((location) => location.id !== id);
    saveTrackedLocations(trackedLocations);
    renderLocationList(getApplications());
    showMessage('Saved location removed.');
  };

  const renderLocationList = (applications) => {
    const locationsListEl = document.querySelector('[data-locations-list]');
    const mapContainer = document.querySelector('[data-location-map]');

    if (!locationsListEl) {
      return;
    }

    const permits = getPermits();
    const validPoints = applications
      .filter((application) => application.status === 'Approved')
      .map((application) => ({
        ...application,
        coordinates: parseCoordinates(application.coordinates),
      }))
      .filter((application) => application.coordinates)
      .map((application) => {
        const permit = permits.find((item) => item.username === application.username);
        const clientName = application.ownerName || application.username || 'Applicant';
        const businessName = application.businessName || 'Unnamed Business';

        return {
          id: application.id,
          title: clientName,
          subtitle: `Business: ${businessName} · Applicant: ${application.username || 'Guest'}`,
          coordinates: application.coordinates,
          source: 'application',
          details: `Barangay: ${application.barangay || 'N/A'}`,
          permitStatus: permit?.status || application.status || 'Pending',
          permitDuration: permit?.permitType || 'Monthly',
          permitAmount: permit?.permitAmount || 1500,
          status: application.status || 'Pending',
        };
      });

    const trackedLocations = getTrackedLocations()
      .map((location) => ({
        ...location,
        coordinates: [Number(location.latitude), Number(location.longitude)],
        source: 'tracked',
        title: location.label || 'Tracked Location',
        subtitle: `Saved: ${location.savedAt || 'Recently added'}`,
        details: `Coordinates: ${Number(location.latitude).toFixed(4)}, ${Number(location.longitude).toFixed(4)}`,
        permitStatus: location.hasPermit ? 'Has permit' : 'No permit',
        permitDuration: location.permitType || 'Monthly',
        permitAmount: location.permitAmount || 1500,
        hasPermit: Boolean(location.hasPermit),
        status: 'Tracked',
      }))
      .filter((location) => !Number.isNaN(location.coordinates[0]) && !Number.isNaN(location.coordinates[1]));

    const currentUser = getCurrentUser();
    const isAdminViewing = currentUser?.role === 'admin';
    const locationEntries = [...validPoints, ...trackedLocations];

    locationsListEl.innerHTML = locationEntries.length > 0
      ? locationEntries.map((entry) => `
          <div class="location-list-item">
            <div>
              <strong>${escapeHtml(entry.title)}</strong>
              <p>${escapeHtml(entry.subtitle)}</p>
              <p>${escapeHtml(entry.details)}</p>
              <p>Permit status: ${escapeHtml(entry.permitStatus)}</p>
              <p>Permit duration: ${escapeHtml(entry.permitDuration || 'Monthly')}</p>
              <p>Permit amount: ₱${Number(entry.permitAmount || 1500).toLocaleString('en-US')}</p>
              <p>Coordinates: ${escapeHtml(entry.coordinates.join(', '))}</p>
            </div>
            <div class="location-actions">
              <button class="secondary" data-action="locate-location" data-id="${escapeHtml(entry.id)}" type="button">Locate</button>
              ${entry.source === 'tracked' && isAdminViewing ? `
                <button class="secondary" data-action="edit-tracked-location" data-id="${escapeHtml(entry.id)}" type="button">Edit</button>
                <button class="delete-location-btn" data-action="delete-tracked-location" data-id="${escapeHtml(entry.id)}" type="button">Delete</button>
              ` : ''}
            </div>
          </div>
        `).join('')
      : '<p>No approved applicant locations or tracked coordinates yet.</p>';

    if (!mapContainer) {
      return;
    }

    if (!locationMap) {
      locationMap = L.map(mapContainer).setView(getDefaultMapCenter(), 13);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors',
      }).addTo(locationMap);
    }

    if (locationLayerGroup) {
      locationLayerGroup.clearLayers();
    }

    locationLayerGroup = L.layerGroup().addTo(locationMap);

    if (locationEntries.length > 0) {
      const centerPoint = locationEntries[locationEntries.length - 1].coordinates;
      locationMap.setView(centerPoint, 14);

      locationEntries.forEach((entry) => {
        const marker = L.marker(entry.coordinates, {
          title: entry.title,
        }).addTo(locationLayerGroup);

        const popupContent = `
          <div class="map-popup">
            <strong>${escapeHtml(entry.title)}</strong>
            <p>${escapeHtml(entry.subtitle)}</p>
            <p>${escapeHtml(entry.details)}</p>
            <p><strong>Permit status:</strong> ${escapeHtml(entry.permitStatus)}</p>
            <p><strong>Permit duration:</strong> ${escapeHtml(entry.permitDuration || 'Monthly')}</p>
            <p><strong>Permit amount:</strong> ₱${Number(entry.permitAmount || 1500).toLocaleString('en-US')}</p>
            <p><strong>Coordinates:</strong> ${escapeHtml(entry.coordinates.join(', '))}</p>
            ${entry.source === 'tracked' ? `<button class="delete-location-btn" data-action="delete-tracked-location" data-id="${escapeHtml(entry.id)}" type="button">Delete</button>` : ''}
          </div>
        `;

        marker.bindPopup(popupContent);

        marker.on('popupopen', () => {
          const popupButton = marker.getPopup()?.getElement()?.querySelector('[data-action="delete-tracked-location"]');
          if (popupButton) {
            popupButton.addEventListener('click', (event) => {
              event.preventDefault();
              removeTrackedLocation(popupButton.getAttribute('data-id'));
            });
          }
        });
      });
    } else {
      locationMap.setView(getDefaultMapCenter(), 13);
    }

    setTimeout(() => {
      if (locationMap) {
        locationMap.invalidateSize();
      }
    }, 150);

    locationsListEl.querySelectorAll('[data-action="locate-location"]').forEach((button) => {
      button.addEventListener('click', (event) => {
        event.preventDefault();
        const id = button.getAttribute('data-id');
        const entry = locationEntries.find((item) => item.id === id);

        if (!entry || !locationMap || !entry.coordinates) {
          return;
        }

        locationMap.setView(entry.coordinates, 16, {
          animate: true,
          duration: 0.7,
        });
      });
    });

    locationsListEl.querySelectorAll('[data-action="edit-tracked-location"]').forEach((button) => {
      button.addEventListener('click', (event) => {
        event.preventDefault();
        const id = button.getAttribute('data-id');
        const location = getTrackedLocations().find((item) => item.id === id);

        if (!location) {
          return;
        }

        const itemContainer = button.closest('.location-list-item');
        if (!itemContainer) {
          return;
        }

        itemContainer.innerHTML = `
          <form class="location-edit-form" data-location-edit-form data-id="${escapeHtml(id)}">
            <div class="location-edit-grid">
              <label>
                Place name
                <input name="label" type="text" value="${escapeHtml(location.label || 'Tracked Location')}" />
              </label>
              <label>
                Latitude
                <input name="latitude" type="text" value="${escapeHtml(location.latitude || '')}" required />
              </label>
              <label>
                Longitude
                <input name="longitude" type="text" value="${escapeHtml(location.longitude || '')}" required />
              </label>
              <label>
                Permit duration
                <select name="permitType">
                  <option value="Monthly" ${location.permitType === 'Monthly' ? 'selected' : ''}>Monthly</option>
                  <option value="Yearly" ${location.permitType === 'Yearly' ? 'selected' : ''}>Yearly</option>
                </select>
              </label>
              <label class="checkbox-row">
                <input name="hasPermit" type="checkbox" ${location.hasPermit ? 'checked' : ''} />
                <span>Has permit</span>
              </label>
            </div>
            <div class="location-edit-actions">
              <button class="primary" type="submit">Save</button>
              <button class="secondary" data-action="cancel-edit" type="button">Cancel</button>
            </div>
          </form>
        `;

        const form = itemContainer.querySelector('[data-location-edit-form]');
        const cancelButton = form?.querySelector('[data-action="cancel-edit"]');

        if (cancelButton) {
          cancelButton.addEventListener('click', () => {
            renderLocationList(getApplications());
          });
        }

        form?.addEventListener('submit', (submitEvent) => {
          submitEvent.preventDefault();
          const formData = new FormData(form);
          const latitude = parseNumericInput(formData.get('latitude'));
          const longitude = parseNumericInput(formData.get('longitude'));

          if (latitude === null || longitude === null) {
            showMessage('Please enter valid latitude and longitude values.');
            return;
          }

          if (Math.abs(latitude) > 90 || Math.abs(longitude) > 180) {
            showMessage('Latitude must be between -90 and 90, and longitude between -180 and 180.');
            return;
          }

          updateTrackedLocation(id, {
            label: String(formData.get('label') || 'Tracked Location').trim(),
            latitude: latitude.toFixed(6),
            longitude: longitude.toFixed(6),
            hasPermit: formData.get('hasPermit') === 'on',
          });
        });
      });
    });

    locationsListEl.querySelectorAll('[data-action="delete-tracked-location"]').forEach((button) => {
      button.addEventListener('click', (event) => {
        event.preventDefault();
        removeTrackedLocation(button.getAttribute('data-id'));
      });
    });
  };

  const ensureAdmin = () => {
    const users = getUsers();
    // Administrative accounts are authenticated only by the server. Never
    // retain an administrator username or password in browser storage.
    const nonAdminUsers = users.filter((user) => user.role !== 'admin');
    if (nonAdminUsers.length !== users.length) {
      saveUsers(nonAdminUsers);
    }

    if (localStorage.getItem(trackedLocationsStorageKey) === null) {
      saveTrackedLocations([]);
    }
  };

  const ensureUserPermit = (username) => {
    const permits = getPermits();
    let permit = permits.find((item) => item.username === username);

    if (!permit) {
      permit = {
        username,
        permitId: `BPLO-${new Date().getFullYear()}-${String(permits.length + 1).padStart(3, '0')}`,
        status: 'Not Started',
        paymentStatus: 'Not Required',
        paymentDue: 'Not set',
        permitType: 'Monthly',
        permitAmount: 1500,
      };
      permits.push(permit);
      savePermits(permits);
    }

    return permit;
  };

  const showMessage = (message) => {
    alert(message);
  };

  const renderApplicationAccess = () => {
    const applicationForm = document.querySelector('#application-form');
    const applicationNote = document.querySelector('#application-note');
    const ownerNameInput = document.querySelector('#owner-name');

    if (!applicationForm || !applicationNote || !ownerNameInput) {
      return;
    }

    const currentUser = getCurrentUser();

    if (!currentUser || currentUser.role !== 'user') {
      applicationForm.style.display = 'none';
      applicationNote.textContent = 'Please sign in as a user first to apply for a business permit.';
      ownerNameInput.value = '';
      return;
    }

    applicationForm.style.display = 'grid';
    applicationNote.textContent = `Signed in as ${currentUser.username}. You can submit your permit application now.`;
    ownerNameInput.value = currentUser.username;
  };

  const renderDashboard = () => {
    if (!dashboardRoot) {
      return;
    }

    const currentUser = getCurrentUser();

    if (!currentUser || currentUser.role !== 'user') {
      window.location.href = 'login.html';
      return;
    }

    const permit = ensureUserPermit(currentUser.username);
    const userApplications = getApplications().filter((application) => application.username === currentUser.username);
    const latestApprovedApplication = userApplications
      .filter((application) => application.status === 'Approved')
      .sort((a, b) => new Date(b.submittedAt) - new Date(a.submittedAt))[0];

    const userNoticeEl = document.querySelector('[data-user-notification]');
    const printButton = document.querySelector('[data-print-permit]');
    const printPermitIdEl = document.querySelector('[data-print-permit-id]');
    const printPermitHolderEl = document.querySelector('[data-print-permit-holder]');
    const printPermitApprovedEl = document.querySelector('[data-print-permit-approved]');
    const printBusinessNameEl = document.querySelector('[data-print-business-name]');
    const printOwnerNameEl = document.querySelector('[data-print-owner-name]');
    const printPermitTypeEl = document.querySelector('[data-print-permit-type]');
    const printPermitAmountEl = document.querySelector('[data-print-permit-amount]');
    const printPaymentStatusEl = document.querySelector('[data-print-payment-status]');
    const printPaymentDueEl = document.querySelector('[data-print-payment-due]');
    const printBarangayEl = document.querySelector('[data-print-barangay]');
    const printCoordinatesEl = document.querySelector('[data-print-coordinates]');
    const printGeneratedAtEl = document.querySelector('[data-print-generated-at]');

    if (latestApprovedApplication && userNoticeEl) {
      userNoticeEl.style.display = 'block';
      userNoticeEl.textContent = latestApprovedApplication.confirmationMessage || `Your permit has been approved and is ready to print.`;
    } else if (userNoticeEl) {
      userNoticeEl.style.display = 'none';
      userNoticeEl.textContent = '';
    }

    if (printButton) {
      if (latestApprovedApplication) {
        printButton.style.display = 'inline-block';
      } else {
        printButton.style.display = 'none';
      }
    }

    if (latestApprovedApplication) {
      const businessName = latestApprovedApplication.businessName || permit.businessName || currentUser.username;
      const ownerName = latestApprovedApplication.ownerName || currentUser.username;
      const coordinatesText = latestApprovedApplication.coordinates || 'Not provided';
      const approvedAtText = latestApprovedApplication.reviewedAt || permit.approvedAt || 'Not approved yet';
      const permitTypeText = permit.permitType || 'Monthly';
      const permitAmountText = `₱${Number(permit.permitAmount || (permit.permitType === 'Yearly' ? 12000 : 1500)).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

      if (printPermitIdEl) printPermitIdEl.textContent = permit.permitId;
      if (printPermitHolderEl) printPermitHolderEl.textContent = permit.holderName || currentUser.username;
      if (printPermitApprovedEl) printPermitApprovedEl.textContent = approvedAtText;
      if (printBusinessNameEl) printBusinessNameEl.textContent = businessName;
      if (printOwnerNameEl) printOwnerNameEl.textContent = ownerName;
      if (printPermitTypeEl) printPermitTypeEl.textContent = permitTypeText;
      if (printPermitAmountEl) printPermitAmountEl.textContent = permitAmountText;
      if (printPaymentStatusEl) printPaymentStatusEl.textContent = permit.paymentStatus;
      if (printPaymentDueEl) printPaymentDueEl.textContent = permit.paymentDue || approvedAtText;
      if (printBarangayEl) printBarangayEl.textContent = latestApprovedApplication.barangay || 'Not provided';
      if (printCoordinatesEl) printCoordinatesEl.textContent = coordinatesText;
      if (printGeneratedAtEl) printGeneratedAtEl.textContent = new Date().toLocaleString();
    }

    const userNameEl = document.querySelector('[data-user-name]');
    const permitIdEl = document.querySelector('[data-permit-id]');
    const permitStatusEl = document.querySelector('[data-permit-status]');
    const permitTypeEl = document.querySelector('[data-permit-type]');
    const permitAmountEl = document.querySelector('[data-permit-amount]');
    const paymentStatusEl = document.querySelector('[data-payment-status]');
    const paymentDueEl = document.querySelector('[data-payment-due]');
    const payButton = document.querySelector('[data-pay-now]');
    const logoutButton = document.querySelector('[data-logout]');

    if (userNameEl) {
      userNameEl.textContent = currentUser.username;
    }

    if (permitIdEl) {
      permitIdEl.textContent = permit.permitId;
    }

    const permitHolderEl = document.querySelector('[data-permit-holder]');
    const permitApprovedEl = document.querySelector('[data-permit-approved]');

    if (permitHolderEl) {
      permitHolderEl.textContent = permit.holderName || currentUser.username;
    }

    if (permitApprovedEl) {
      permitApprovedEl.textContent = permit.approvedAt || 'Not approved yet';
    }

    if (permitStatusEl) {
      permitStatusEl.textContent = permit.status;
    }

    if (permitTypeEl) {
      permitTypeEl.textContent = permit.permitType || 'Monthly';
    }

    if (permitAmountEl) {
      const amount = permit.permitAmount || (permit.permitType === 'Yearly' ? 12000 : 1500);
      permitAmountEl.textContent = `₱${Number(amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    }

    if (paymentStatusEl) {
      paymentStatusEl.textContent = permit.paymentStatus;
    }

    if (paymentDueEl) {
      paymentDueEl.textContent = permit.paymentDue;
    }

    if (payButton) {
      const shouldShowPay = permit.status === 'Approved' && permit.paymentStatus !== 'Paid';
      payButton.style.display = shouldShowPay ? 'inline-block' : 'none';

      if (!payButton.dataset.paymentHandlerAttached) {
        payButton.addEventListener('click', () => {
          const permits = getPermits();
          const targetPermit = permits.find((item) => item.username === currentUser.username);

          if (!targetPermit) {
            showMessage('No permit record found.');
            return;
          }

          const formattedDue = Number(targetPermit.permitAmount || (targetPermit.permitType === 'Yearly' ? 12000 : 1500)).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
          const rawAmount = prompt(`Enter the amount you are paying now (PHP). Total due: ₱${formattedDue}`);
          if (rawAmount === null) {
            return;
          }

          const amountValue = parseFloat(String(rawAmount).replace(/[^0-9.]/g, ''));
          if (Number.isNaN(amountValue) || amountValue <= 0) {
            showMessage('Please enter a valid payment amount.');
            return;
          }

          const amountPaid = Number(amountValue.toFixed(2));
          const totalDue = Number(targetPermit.permitAmount || (targetPermit.permitType === 'Yearly' ? 12000 : 1500));
          targetPermit.lastPayment = `₱${amountPaid.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
          targetPermit.paymentTimestamp = new Date().toLocaleString();

          if (amountPaid >= totalDue) {
            targetPermit.paymentStatus = 'Paid';
            targetPermit.status = 'Payment Confirmed';
            targetPermit.paymentDue = 'Paid in full';
          } else {
            targetPermit.paymentStatus = `Partial Payment: ₱${amountPaid.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            targetPermit.paymentDue = `Remaining: ₱${(totalDue - amountPaid).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
          }

          savePermits(permits);
          showMessage(`Payment of ₱${amountPaid.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} received.`);
          renderDashboard();
        });
        payButton.dataset.paymentHandlerAttached = 'true';
      }
    }

    if (printButton && !printButton.dataset.printHandlerAttached) {
      printButton.addEventListener('click', () => {
        window.print();
      });
      printButton.dataset.printHandlerAttached = 'true';
    }

    if (logoutButton) {
      logoutButton.addEventListener('click', (event) => {
        event.preventDefault();
        logoutUser();
      });
    }
  };

  const renderAdminDashboard = () => {
    if (!adminRoot) {
      return;
    }

    const currentUser = getCurrentUser();

    if (!currentUser || currentUser.role !== 'admin') {
      window.location.href = 'login.html';
      return;
    }

    const users = getUsers();
    const permits = getPermits();
    const applications = getApplications();
    const adminNameEl = document.querySelector('[data-admin-name]');
    const userCountEl = document.querySelector('[data-user-count]');
    const permitCountEl = document.querySelector('[data-permit-count]');
    const paidCountEl = document.querySelector('[data-paid-count]');
    const applicantListEl = document.querySelector('[data-applicant-list]');
    const pendingApplicationsListEl = document.querySelector('[data-pending-applications-list]');
    const approvedApplicationsListEl = document.querySelector('[data-approved-applications-list]');
    const rejectedApplicationsListEl = document.querySelector('[data-rejected-applications-list]');

    if (adminSearchInput) {
      adminSearchInput.value = adminSearchTerm;
    }

    if (adminNameEl) {
      adminNameEl.textContent = currentUser.username;
    }

    if (userCountEl) {
      userCountEl.textContent = users.filter((user) => user.role === 'user').length;
    }

    if (permitCountEl) {
      permitCountEl.textContent = permits.length;
    }

    if (paidCountEl) {
      paidCountEl.textContent = permits.filter((permit) => permit.paymentStatus === 'Paid').length;
    }

    if (applicantListEl) {
      const userRows = users
        .filter((user) => user.role === 'user')
        .map((user) => {
          const permit = permits.find((item) => item.username === user.username);
          const paymentStatus = permit?.paymentStatus || 'Pending';
          const permitStatus = permit?.status || 'No permit created';
          const badgeClass = paymentStatus === 'Paid' ? 'paid' : 'pending';

          return `
            <div class="admin-item">
              <strong>${escapeHtml(user.username)}</strong>
              <p>Last login: ${escapeHtml(user.lastLogin || 'Not signed in yet')}</p>
              <p>Status: <span class="badge ${badgeClass}">${escapeHtml(paymentStatus)}</span></p>
              <p>Permit status: ${escapeHtml(permitStatus)}</p>
            </div>
          `;
        })
        .join('');

      applicantListEl.innerHTML = userRows || '<p>No applicant accounts yet.</p>';
    }

    const normalizedSearch = adminSearchTerm.trim().toLowerCase();
    const filterApplications = (list) => {
      if (!normalizedSearch) {
        return list;
      }

      return list.filter((application) => {
        const searchableText = [
          application.username,
          application.ownerName,
          application.businessName,
          application.barangay,
          application.businessCategory,
          application.notes,
        ]
          .filter(Boolean)
          .join(' ')
          .toLowerCase();

        return searchableText.includes(normalizedSearch);
      });
    };

    const pendingApplications = filterApplications(
      applications.filter((application) => application.status !== 'Approved' && application.status !== 'Rejected')
    );
    const approvedApplications = filterApplications(
      applications.filter((application) => application.status === 'Approved')
    );
    const rejectedApplications = filterApplications(
      applications.filter((application) => application.status === 'Rejected')
    );

    if (pendingApplicationsListEl) {
      pendingApplicationsListEl.innerHTML = pendingApplications.length > 0
        ? pendingApplications.map((application) => {
          const badgeClass = 'pending';
          return `
            <div class="application-item">
              <strong>${escapeHtml(application.businessName || 'Unnamed Business')}</strong>
              <p>Applicant: ${escapeHtml(application.username || 'Guest')}</p>
              <p>Owner: ${escapeHtml(application.ownerName || 'N/A')}</p>
              <p>Category: ${escapeHtml(application.businessCategory || 'N/A')}</p>
              <p>Barangay: ${escapeHtml(application.barangay || 'N/A')}</p>
              <p>Coordinates: ${escapeHtml(application.coordinates || 'N/A')}</p>
              <p>Notes: ${escapeHtml(application.notes || 'No notes')}</p>
              <p>Submitted: ${escapeHtml(application.submittedAt || 'N/A')}</p>
              <p>Files: ${escapeHtml(String(application.attachments?.length || 0))}</p>
              ${buildAttachmentMarkup(application.attachments || [])}
              <p>Status: <span class="badge ${badgeClass}">${escapeHtml(application.status || 'Pending Review')}</span></p>
              <div style="margin-top: 10px; display: flex; gap: 8px;">
                <button class="primary" type="button" data-action="approve" data-id="${escapeHtml(application.id)}">Approve</button>
                <button class="secondary" type="button" data-action="reject" data-id="${escapeHtml(application.id)}">Reject</button>
              </div>
            </div>
          `;
        }).join('')
        : '<p>No pending applications.</p>';

      pendingApplicationsListEl.querySelectorAll('[data-action="approve"]').forEach((button) => {
        button.addEventListener('click', () => {
          const id = button.getAttribute('data-id');
          const applicationsToUpdate = getApplications();
          const application = applicationsToUpdate.find((item) => item.id === id);

          if (application) {
            const approvalTime = new Date().toLocaleString();
            application.status = 'Approved';
            application.reviewedAt = approvalTime;
            application.reviewedBy = currentUser.username;
            application.confirmationMessage = `Congratulations ${application.username}, your permit for ${application.businessName || 'your business'} has been approved. You can now print it from your dashboard.`;
            const permitsToUpdate = getPermits();
            const permit = permitsToUpdate.find((item) => item.username === application.username);

            if (permit) {
              permit.status = 'Approved';
              permit.paymentStatus = 'Pending Payment';
              permit.holderName = application.ownerName || application.username;
              permit.businessName = application.businessName || permit.businessName;
              permit.approvedAt = approvalTime;
              permit.paymentDue = approvalTime;
            }

            saveApplications(applicationsToUpdate);
            savePermits(permitsToUpdate);
            showMessage(`Application approved for ${application.username}. A confirmation has been stored for the user.`);
            renderAdminDashboard();
            renderLocationList(getApplications());
          }
        });
      });

      pendingApplicationsListEl.querySelectorAll('[data-action="reject"]').forEach((button) => {
        button.addEventListener('click', () => {
          const id = button.getAttribute('data-id');
          const applicationsToUpdate = getApplications();
          const application = applicationsToUpdate.find((item) => item.id === id);

          if (application) {
            application.status = 'Rejected';
            application.reviewedAt = new Date().toLocaleString();
            application.reviewedBy = currentUser.username;
            const permitsToUpdate = getPermits();
            const permit = permitsToUpdate.find((item) => item.username === application.username);

            if (permit) {
              permit.status = 'Rejected';
            }

            saveApplications(applicationsToUpdate);
            savePermits(permitsToUpdate);
            showMessage(`Application rejected for ${application.username}.`);
            renderAdminDashboard();
            renderLocationList(getApplications());
          }
        });
      });
    }

    if (approvedApplicationsListEl) {
      approvedApplicationsListEl.innerHTML = approvedApplications.length > 0
        ? approvedApplications.map((application) => {
          const badgeClass = 'paid';
          return `
            <div class="application-item">
              <strong>${escapeHtml(application.businessName || 'Unnamed Business')}</strong>
              <p>Applicant: ${escapeHtml(application.username || 'Guest')}</p>
              <p>Owner: ${escapeHtml(application.ownerName || 'N/A')}</p>
              <p>Barangay: ${escapeHtml(application.barangay || 'N/A')}</p>
              <p>Coordinates: ${escapeHtml(application.coordinates || 'N/A')}</p>
              <p>Status: <span class="badge ${badgeClass}">Approved</span></p>
            </div>
          `;
        }).join('')
        : '<p>No approved applications.</p>';
    }

    if (rejectedApplicationsListEl) {
      rejectedApplicationsListEl.innerHTML = rejectedApplications.length > 0
        ? rejectedApplications.map((application) => {
          return `
            <div class="application-item">
              <strong>${escapeHtml(application.businessName || 'Unnamed Business')}</strong>
              <p>Applicant: ${escapeHtml(application.username || 'Guest')}</p>
              <p>Owner: ${escapeHtml(application.ownerName || 'N/A')}</p>
              <p>Barangay: ${escapeHtml(application.barangay || 'N/A')}</p>
              <p>Status: <span class="badge pending">Rejected</span></p>
            </div>
          `;
        }).join('')
        : '<p>No rejected applications.</p>';
    }

    renderLocationList(applications);
  };

  ensureAdmin();
  updateSiteNav();
  renderApplicationAccess();

  if (applicationForm) {
    const currentUser = getCurrentUser();

    if (!currentUser || currentUser.role !== 'user') {
      if (currentUser?.role === 'admin') {
        window.location.href = 'admin.html';
      } else {
        window.location.href = 'login.html';
      }
    } else {
      applicationForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const name = document.querySelector('#owner-name')?.value || 'Applicant';
        const business = document.querySelector('#business-name')?.value || 'Business';
        const category = document.querySelector('#application-form select')?.value || 'Retail';
        const barangay = document.querySelector('#application-form input[placeholder="Enter Barangay"]')?.value || 'Not provided';
        const coordinatesInput = document.querySelector('#coordinates-input') || document.querySelector('#application-form input[placeholder="10.2110, 122.9892"]');
        const coordinates = coordinatesInput?.value?.trim() || 'Not provided';
        const notes = document.querySelector('#application-form textarea')?.value || 'No notes';
        const fileInput = document.querySelector('#application-form input[type="file"]');
        const username = currentUser.username;

        const attachments = await readFilesAsDataUrl(fileInput?.files || []);

        const permits = getPermits();
        let permit = permits.find((item) => item.username === username);
        const permitType = document.querySelector('#permit-type-select')?.value || 'Monthly';
        const permitAmount = permitType === 'Yearly' ? 12000 : 1500;

        const parsedCoordinates = parseCoordinates(coordinates);
        if (parsedCoordinates) {
          const [lat, lng] = parsedCoordinates;
          const trackedLocations = getTrackedLocations();
          trackedLocations.unshift({
            id: `LOC-${Date.now()}`,
            label: business || 'Applicant location',
            latitude: lat.toFixed(6),
            longitude: lng.toFixed(6),
            savedAt: new Date().toLocaleString(),
            createdBy: username,
            createdByRole: 'user',
            permitType,
            permitAmount,
            hasPermit: false,
          });
          saveTrackedLocations(trackedLocations);
        }

        if (!permit) {
          permit = {
            username,
            permitId: `BPLO-${new Date().getFullYear()}-${String(permits.length + 1).padStart(3, '0')}`,
            status: 'Pending Review',
            paymentStatus: 'Pending',
            paymentDue: '2026-08-15',
            permitType,
            permitAmount,
          };
          permits.push(permit);
        } else {
          permit.status = 'Pending Review';
          permit.paymentStatus = 'Pending';
          permit.permitType = permitType;
          permit.permitAmount = permitAmount;
        }
        savePermits(permits);

        const applications = getApplications();
        applications.unshift({
          id: `APP-${Date.now()}`,
          username,
          ownerName: name,
          businessName: business,
          businessCategory: category,
          barangay,
          coordinates,
          notes,
          attachments,
          submittedAt: new Date().toLocaleString(),
          status: 'Pending Review',
          paymentStatus: 'Pending',
        });
        saveApplications(applications);

        alert(`Application submitted for ${business} by ${name}. The BPLO will review your documents shortly.`);
        applicationForm.reset();
        renderAdminDashboard();
      });
    }
  }

  if (loginForm) {
    loginForm.addEventListener('submit', (event) => {
      event.preventDefault();
      const username = document.querySelector('#login-username')?.value.trim();
      const password = document.querySelector('#login-password')?.value;

      if (!username || !password) {
        showMessage('Please enter both username and password.');
        return;
      }

      const users = getUsers();
      const matchedAdmin = users.find((user) => user.username === username && user.password === password && user.role === 'admin');
      const matchedUser = users.find((user) => user.username === username && user.password === password && user.role === 'user');

      if (matchedAdmin) {
        matchedAdmin.lastLogin = new Date().toLocaleString();
        saveUsers(users);
        setCurrentUser({ username: matchedAdmin.username, role: matchedAdmin.role });
        window.location.href = 'admin.html';
      } else if (matchedUser) {
        matchedUser.lastLogin = new Date().toLocaleString();
        saveUsers(users);
        setCurrentUser({ username: matchedUser.username, role: matchedUser.role });
        window.location.href = 'dashboard.html';
      } else {
        showMessage('Invalid username or password. Please contact the system administrator if you need account access.');
      }
    });
  }

  if (signupForm) {
    signupForm.addEventListener('submit', (event) => {
      event.preventDefault();
      const username = document.querySelector('#signup-username')?.value.trim();
      const password = document.querySelector('#signup-password')?.value;
      const confirmPassword = document.querySelector('#signup-confirm-password')?.value;

      if (!username || !password || !confirmPassword) {
        showMessage('Please fill in all fields.');
        return;
      }

      if (password.length < 4) {
        showMessage('Password must be at least 4 characters long.');
        return;
      }

      if (password !== confirmPassword) {
        showMessage('Passwords do not match.');
        return;
      }

      const users = getUsers();
      const existingUser = users.some((user) => user.username === username);

      if (existingUser) {
        showMessage('That username is already taken. Please choose another one.');
        return;
      }

      users.push({ username, password, role: 'user', lastLogin: new Date().toLocaleString() });
      saveUsers(users);
      ensureUserPermit(username);
      setCurrentUser({ username, role: 'user' });

      showMessage('Account created successfully. You can now log in as a user.');
      signupForm.reset();
      renderApplicationAccess();
      window.location.href = 'dashboard.html';
    });
  }

  if (locationForm) {
    locationForm.addEventListener('submit', (event) => {
      event.preventDefault();
      const latitude = parseNumericInput(document.querySelector('#tracked-latitude')?.value);
      const longitude = parseNumericInput(document.querySelector('#tracked-longitude')?.value);
      const label = document.querySelector('#tracked-label')?.value.trim() || 'Applicant location';

      if (latitude === null || longitude === null) {
        showMessage('Please enter valid latitude and longitude values.');
        return;
      }

      if (Math.abs(latitude) > 90 || Math.abs(longitude) > 180) {
        showMessage('Latitude must be between -90 and 90, and longitude between -180 and 180.');
        return;
      }

      const trackedLocations = getTrackedLocations();
      const currentUser = getCurrentUser();
      trackedLocations.unshift({
        id: `LOC-${Date.now()}`,
        label,
        latitude: latitude.toFixed(6),
        longitude: longitude.toFixed(6),
        savedAt: new Date().toLocaleString(),
        createdBy: currentUser?.username || 'admin',
        createdByRole: currentUser?.role || 'admin',
        permitType: 'Monthly',
        permitAmount: 1500,
      });
      saveTrackedLocations(trackedLocations);
      locationForm.reset();
      renderLocationList(getApplications());
      showMessage(`Location saved for ${label}.`);
    });
  }

  renderDashboard();
  renderApplicationAccess();
  renderAdminDashboard();
});
