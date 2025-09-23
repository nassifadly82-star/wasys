/**
 * =====================================================
 * WaSys - Main JavaScript File
 * =====================================================
 * الملف الرئيسي للجافا سكريبت المحدث
 * 
 * @file assets/js/main.js
 * @version 2.0.0
 * @author WaSys Development Team
 * @license MIT
 * =====================================================
 */

// Global WaSys Object
window.WaSys = {
    version: '2.0.0',
    config: {
        apiBaseUrl: './api/',
        debug: false,
        theme: localStorage.getItem('theme') || 'light',
        language: localStorage.getItem('language') || 'ar',
        notifications: {
            duration: 5000,
            position: 'top-left'
        }
    },
    
    // Event system
    events: {},
    
    // Utility methods
    utils: {},
    
    // Components
    components: {},
    
    // API methods
    api: {},
    
    // UI methods
    ui: {}
};

/**
 * =====================================================
 * Event System
 * =====================================================
 */
WaSys.on = function(event, callback) {
    if (!this.events[event]) {
        this.events[event] = [];
    }
    this.events[event].push(callback);
};

WaSys.emit = function(event, data) {
    if (this.events[event]) {
        this.events[event].forEach(callback => {
            try {
                callback(data);
            } catch (error) {
                console.error('Event callback error:', error);
            }
        });
    }
};

WaSys.off = function(event, callback) {
    if (this.events[event]) {
        const index = this.events[event].indexOf(callback);
        if (index > -1) {
            this.events[event].splice(index, 1);
        }
    }
};

/**
 * =====================================================
 * Utility Functions
 * =====================================================
 */
WaSys.utils = {
    // Format numbers
    formatNumber: function(num) {
        return new Intl.NumberFormat('ar-SA').format(num);
    },
    
    // Format currency
    formatCurrency: function(amount, currency = 'SAR') {
        return new Intl.NumberFormat('ar-SA', {
            style: 'currency',
            currency: currency
        }).format(amount);
    },
    
    // Format date
    formatDate: function(date, options = {}) {
        const defaultOptions = {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            locale: WaSys.config.language === 'ar' ? 'ar-SA' : 'en-US'
        };
        
        return new Intl.DateTimeFormat(defaultOptions.locale, {
            ...defaultOptions,
            ...options
        }).format(new Date(date));
    },
    
    // Format time
    formatTime: function(date) {
        return new Intl.DateTimeFormat(WaSys.config.language === 'ar' ? 'ar-SA' : 'en-US', {
            hour: '2-digit',
            minute: '2-digit',
            hour12: false
        }).format(new Date(date));
    },
    
    // Format file size
    formatFileSize: function(bytes) {
        if (bytes === 0) return '0 بايت';
        
        const k = 1024;
        const sizes = ['بايت', 'كيلوبايت', 'ميجابايت', 'جيجابايت'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        
        return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
    },
    
    // Validate email
    validateEmail: function(email) {
        const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return re.test(email);
    },
    
    // Validate phone (Saudi format)
    validatePhone: function(phone) {
        const re = /^(05|5)[0-9]{8}$/;
        return re.test(phone.replace(/[^0-9]/g, ''));
    },
    
    // Generate UUID
    generateUUID: function() {
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
            const r = Math.random() * 16 | 0;
            const v = c === 'x' ? r : (r & 0x3 | 0x8);
            return v.toString(16);
        });
    },
    
    // Debounce function
    debounce: function(func, wait, immediate) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                timeout = null;
                if (!immediate) func.apply(this, args);
            };
            const callNow = immediate && !timeout;
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
            if (callNow) func.apply(this, args);
        };
    },
    
    // Throttle function
    throttle: function(func, limit) {
        let inThrottle;
        return function(...args) {
            if (!inThrottle) {
                func.apply(this, args);
                inThrottle = true;
                setTimeout(() => inThrottle = false, limit);
            }
        };
    },
    
    // Deep clone object
    deepClone: function(obj) {
        if (obj === null || typeof obj !== 'object') return obj;
        if (obj instanceof Date) return new Date(obj.getTime());
        if (obj instanceof Array) return obj.map(item => this.deepClone(item));
        if (typeof obj === 'object') {
            const clonedObj = {};
            Object.keys(obj).forEach(key => {
                clonedObj[key] = this.deepClone(obj[key]);
            });
            return clonedObj;
        }
    },
    
    // Get query parameters
    getQueryParams: function() {
        const params = {};
        const queryString = window.location.search.slice(1);
        const pairs = queryString.split('&');
        
        pairs.forEach(pair => {
            const [key, value] = pair.split('=');
            if (key) {
                params[decodeURIComponent(key)] = decodeURIComponent(value || '');
            }
        });
        
        return params;
    },
    
    // Set query parameter
    setQueryParam: function(key, value) {
        const url = new URL(window.location);
        url.searchParams.set(key, value);
        window.history.pushState({}, '', url);
    }
};

/**
 * =====================================================
 * API Methods
 * =====================================================
 */
WaSys.api = {
    // Base request method
    request: function(endpoint, options = {}) {
        const defaultOptions = {
            method: 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin'
        };
        
        const config = { ...defaultOptions, ...options };
        
        // Add CSRF token if available
        const csrfToken = document.querySelector('meta[name="csrf-token"]');
        if (csrfToken) {
            config.headers['X-CSRF-TOKEN'] = csrfToken.getAttribute('content');
        }
        
        const url = endpoint.startsWith('http') ? endpoint : WaSys.config.apiBaseUrl + endpoint;
        
        return fetch(url, config)
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .catch(error => {
                WaSys.emit('api:error', { error, endpoint });
                throw error;
            });
    },
    
    // GET request
    get: function(endpoint, params = {}) {
        const queryString = new URLSearchParams(params).toString();
        const url = queryString ? `${endpoint}?${queryString}` : endpoint;
        return this.request(url);
    },
    
    // POST request
    post: function(endpoint, data = {}) {
        return this.request(endpoint, {
            method: 'POST',
            body: JSON.stringify(data)
        });
    },
    
    // PUT request
    put: function(endpoint, data = {}) {
        return this.request(endpoint, {
            method: 'PUT',
            body: JSON.stringify(data)
        });
    },
    
    // DELETE request
    delete: function(endpoint) {
        return this.request(endpoint, {
            method: 'DELETE'
        });
    },
    
    // Upload file
    upload: function(endpoint, formData) {
        return fetch(WaSys.config.apiBaseUrl + endpoint, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        }).then(response => response.json());
    }
};

/**
 * =====================================================
 * UI Methods
 * =====================================================
 */
WaSys.ui = {
    // Show loading overlay
    showLoading: function(element) {
        if (typeof element === 'string') {
            element = document.querySelector(element);
        }
        
        if (element) {
            element.classList.add('loading');
        }
    },
    
    // Hide loading overlay
    hideLoading: function(element) {
        if (typeof element === 'string') {
            element = document.querySelector(element);
        }
        
        if (element) {
            element.classList.remove('loading');
        }
    },
    
    // Show modal
    showModal: function(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.add('show');
            document.body.classList.add('modal-open');
            
            // Focus management
            const focusableElements = modal.querySelectorAll(
                'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
            );
            if (focusableElements.length) {
                focusableElements[0].focus();
            }
            
            WaSys.emit('modal:show', { modalId, modal });
        }
    },
    
    // Hide modal
    hideModal: function(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('show');
            document.body.classList.remove('modal-open');
            WaSys.emit('modal:hide', { modalId, modal });
        }
    },
    
    // Toggle dropdown
    toggleDropdown: function(dropdownId) {
        const dropdown = document.getElementById(dropdownId);
        if (dropdown) {
            dropdown.classList.toggle('show');
            
            if (dropdown.classList.contains('show')) {
                WaSys.emit('dropdown:show', { dropdownId, dropdown });
            } else {
                WaSys.emit('dropdown:hide', { dropdownId, dropdown });
            }
        }
    },
    
    // Close all dropdowns
    closeAllDropdowns: function() {
        document.querySelectorAll('.dropdown-menu.show').forEach(dropdown => {
            dropdown.classList.remove('show');
        });
    },
    
    // Animate element
    animate: function(element, animation, duration = 300) {
        if (typeof element === 'string') {
            element = document.querySelector(element);
        }
        
        if (!element) return Promise.resolve();
        
        return new Promise(resolve => {
            element.style.animationDuration = duration + 'ms';
            element.classList.add('animate__animated', `animate__${animation}`);
            
            const handleAnimationEnd = () => {
                element.classList.remove('animate__animated', `animate__${animation}`);
                element.removeEventListener('animationend', handleAnimationEnd);
                resolve();
            };
            
            element.addEventListener('animationend', handleAnimationEnd);
        });
    },
    
    // Smooth scroll to element
    scrollTo: function(target, offset = 0) {
        let targetElement;
        
        if (typeof target === 'string') {
            targetElement = document.querySelector(target);
        } else {
            targetElement = target;
        }
        
        if (targetElement) {
            const targetPosition = targetElement.offsetTop - offset;
            window.scrollTo({
                top: targetPosition,
                behavior: 'smooth'
            });
        }
    }
};

/**
 * =====================================================
 * Form Handling
 * =====================================================
 */
WaSys.forms = {
    // Validate form
    validate: function(form) {
        if (typeof form === 'string') {
            form = document.querySelector(form);
        }
        
        if (!form) return false;
        
        let isValid = true;
        const errors = [];
        
        // Clear previous errors
        form.querySelectorAll('.form-error').forEach(error => {
            error.remove();
        });
        
        form.querySelectorAll('input, textarea, select').forEach(field => {
            field.classList.remove('error');
            
            // Required fields
            if (field.hasAttribute('required') && !field.value.trim()) {
                this.showFieldError(field, 'هذا الحقل مطلوب');
                isValid = false;
                errors.push(`${field.name || field.id}: مطلوب`);
                return;
            }
            
            // Email validation
            if (field.type === 'email' && field.value && !WaSys.utils.validateEmail(field.value)) {
                this.showFieldError(field, 'البريد الإلكتروني غير صحيح');
                isValid = false;
                errors.push(`${field.name || field.id}: بريد غير صحيح`);
            }
            
            // Phone validation
            if (field.type === 'tel' && field.value && !WaSys.utils.validatePhone(field.value)) {
                this.showFieldError(field, 'رقم الهاتف غير صحيح');
                isValid = false;
                errors.push(`${field.name || field.id}: هاتف غير صحيح`);
            }
            
            // Min length
            const minLength = field.getAttribute('minlength');
            if (minLength && field.value.length < parseInt(minLength)) {
                this.showFieldError(field, `يجب أن يكون ${minLength} أحرف على الأقل`);
                isValid = false;
            }
            
            // Max length
            const maxLength = field.getAttribute('maxlength');
            if (maxLength && field.value.length > parseInt(maxLength)) {
                this.showFieldError(field, `يجب أن يكون ${maxLength} أحرف كحد أقصى`);
                isValid = false;
            }
        });
        
        WaSys.emit('form:validate', { form, isValid, errors });
        
        return isValid;
    },
    
    // Show field error
    showFieldError: function(field, message) {
        field.classList.add('error');
        
        const errorElement = document.createElement('div');
        errorElement.className = 'form-error';
        errorElement.textContent = message;
        
        field.parentNode.appendChild(errorElement);
    },
    
    // Serialize form data
    serialize: function(form) {
        if (typeof form === 'string') {
            form = document.querySelector(form);
        }
        
        if (!form) return {};
        
        const formData = new FormData(form);
        const data = {};
        
        for (let [key, value] of formData.entries()) {
            if (data[key]) {
                if (Array.isArray(data[key])) {
                    data[key].push(value);
                } else {
                    data[key] = [data[key], value];
                }
            } else {
                data[key] = value;
            }
        }
        
        return data;
    },
    
    // Reset form
    reset: function(form) {
        if (typeof form === 'string') {
            form = document.querySelector(form);
        }
        
        if (form) {
            form.reset();
            
            // Clear errors
            form.querySelectorAll('.form-error').forEach(error => {
                error.remove();
            });
            
            form.querySelectorAll('.error').forEach(field => {
                field.classList.remove('error');
            });
            
            WaSys.emit('form:reset', { form });
        }
    },
    
    // Submit form via AJAX
    submit: function(form, endpoint, options = {}) {
        if (typeof form === 'string') {
            form = document.querySelector(form);
        }
        
        if (!form) {
            return Promise.reject(new Error('Form not found'));
        }
        
        if (!this.validate(form)) {
            return Promise.reject(new Error('Form validation failed'));
        }
        
        const formData = this.serialize(form);
        
        WaSys.ui.showLoading(form);
        
        return WaSys.api.post(endpoint, formData)
            .then(response => {
                WaSys.emit('form:submit:success', { form, response });
                
                if (options.reset) {
                    this.reset(form);
                }
                
                if (options.redirect) {
                    window.location.href = options.redirect;
                }
                
                return response;
            })
            .catch(error => {
                WaSys.emit('form:submit:error', { form, error });
                throw error;
            })
            .finally(() => {
                WaSys.ui.hideLoading(form);
            });
    }
};

/**
 * =====================================================
 * Toast Notification System
 * =====================================================
 */
function showToast(type = 'info', title = '', message = '', duration = 5000) {
    const container = document.getElementById('toastContainer') || createToastContainer();
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    
    const icons = {
        success: 'fa-check',
        error: 'fa-times',
        warning: 'fa-exclamation-triangle',
        info: 'fa-info'
    };
    
    toast.innerHTML = `
        <div class="toast-icon">
            <i class="fas ${icons[type] || icons.info}"></i>
        </div>
        <div class="toast-content">
            ${title ? `<div class="toast-title">${title}</div>` : ''}
            <div class="toast-message">${message}</div>
        </div>
        <button class="toast-close">
            <i class="fas fa-times"></i>
        </button>
        <div class="toast-progress" style="width: 100%"></div>
    `;
    
    container.appendChild(toast);
    
    // Show toast
    setTimeout(() => {
        toast.classList.add('show');
    }, 100);
    
    // Progress bar animation
    const progress = toast.querySelector('.toast-progress');
    setTimeout(() => {
        progress.style.width = '0%';
        progress.style.transition = `width ${duration}ms linear`;
    }, 200);
    
    // Close button
    const closeBtn = toast.querySelector('.toast-close');
    closeBtn.addEventListener('click', () => {
        removeToast(toast);
    });
    
    // Auto remove
    setTimeout(() => {
        removeToast(toast);
    }, duration);
}

function removeToast(toast) {
    toast.classList.remove('show');
    setTimeout(() => {
        if (toast.parentNode) {
            toast.parentNode.removeChild(toast);
        }
    }, 300);
}

function createToastContainer() {
    const container = document.createElement('div');
    container.id = 'toastContainer';
    container.className = 'toast-container';
    container.style.cssText = `
        position: fixed;
        top: var(--space-6);
        right: var(--space-6);
        z-index: var(--z-tooltip);
        display: flex;
        flex-direction: column;
        gap: var(--space-2);
        max-width: 400px;
    `;
    document.body.appendChild(container);
    return container;
}

/**
 * =====================================================
 * File Upload Handler
 * =====================================================
 */
WaSys.upload = {
    // Handle file input change
    handleFiles: function(input, options = {}) {
        const files = Array.from(input.files);
        const previews = [];
        
        files.forEach(file => {
            if (this.validateFile(file, options)) {
                const preview = this.createPreview(file, options);
                if (preview) {
                    previews.push(preview);
                }
            }
        });
        
        WaSys.emit('files:selected', { files, previews, input });
        
        return previews;
    },
    
    // Validate file
    validateFile: function(file, options = {}) {
        const maxSize = options.maxSize || 10 * 1024 * 1024; // 10MB
        const allowedTypes = options.allowedTypes || ['image/*', 'application/pdf'];
        
        if (file.size > maxSize) {
            showToast('error', 'ملف كبير جداً', `حجم الملف يجب أن يكون أقل من ${WaSys.utils.formatFileSize(maxSize)}`);
            return false;
        }
        
        const fileType = file.type;
        const isAllowed = allowedTypes.some(type => {
            if (type.endsWith('/*')) {
                return fileType.startsWith(type.slice(0, -1));
            }
            return fileType === type;
        });
        
        if (!isAllowed) {
            showToast('error', 'نوع ملف غير مدعوم', 'نوع الملف المحدد غير مسموح');
            return false;
        }
        
        return true;
    },
    
    // Create file preview
    createPreview: function(file, options = {}) {
        const preview = {
            file: file,
            name: file.name,
            size: file.size,
            type: file.type,
            url: null,
            element: null
        };
        
        if (file.type.startsWith('image/')) {
            const reader = new FileReader();
            reader.onload = function(e) {
                preview.url = e.target.result;
                WaSys.emit('file:preview', preview);
            };
            reader.readAsDataURL(file);
        }
        
        return preview;
    },
    
    // Upload file with progress
    uploadWithProgress: function(file, endpoint, options = {}) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            const formData = new FormData();
            
            formData.append('file', file);
            
            // Add additional data
            if (options.data) {
                Object.keys(options.data).forEach(key => {
                    formData.append(key, options.data[key]);
                });
            }
            
            // Progress tracking
            xhr.upload.addEventListener('progress', (e) => {
                if (e.lengthComputable) {
                    const progress = Math.round((e.loaded / e.total) * 100);
                    WaSys.emit('file:upload:progress', { file, progress });
                }
            });
            
            // Success
            xhr.addEventListener('load', () => {
                if (xhr.status === 200) {
                    try {
                        const response = JSON.parse(xhr.responseText);
                        WaSys.emit('file:upload:success', { file, response });
                        resolve(response);
                    } catch (error) {
                        reject(new Error('Invalid response format'));
                    }
                } else {
                    reject(new Error(`Upload failed: ${xhr.status}`));
                }
            });
            
            // Error
            xhr.addEventListener('error', () => {
                const error = new Error('Upload failed');
                WaSys.emit('file:upload:error', { file, error });
                reject(error);
            });
            
            // Start upload
            xhr.open('POST', WaSys.config.apiBaseUrl + endpoint);
            xhr.send(formData);
        });
    }
};

/**
 * =====================================================
 * Data Table Handler
 * =====================================================
 */
WaSys.datatable = {
    // Initialize data table
    init: function(tableId, options = {}) {
        const table = document.getElementById(tableId);
        if (!table) return null;
        
        const config = {
            sortable: true,
            searchable: true,
            pagination: true,
            pageSize: 10,
            ...options
        };
        
        // Add table wrapper
        const wrapper = document.createElement('div');
        wrapper.className = 'datatable-wrapper';
        table.parentNode.insertBefore(wrapper, table);
        wrapper.appendChild(table);
        
        // Add search if enabled
        if (config.searchable) {
            this.addSearch(wrapper, table);
        }
        
        // Add sorting if enabled
        if (config.sortable) {
            this.addSorting(table);
        }
        
        // Add pagination if enabled
        if (config.pagination) {
            this.addPagination(wrapper, table, config.pageSize);
        }
        
        return {
            table,
            wrapper,
            config,
            refresh: () => this.refresh(table),
            search: (query) => this.search(table, query),
            sort: (column, direction) => this.sort(table, column, direction)
        };
    },
    
    // Add search functionality
    addSearch: function(wrapper, table) {
        const searchContainer = document.createElement('div');
        searchContainer.className = 'datatable-search';
        searchContainer.innerHTML = `
            <div class="search-box">
                <input type="text" class="form-control" placeholder="بحث...">
                <i class="fas fa-search search-icon"></i>
            </div>
        `;
        
        wrapper.insertBefore(searchContainer, table);
        
        const searchInput = searchContainer.querySelector('input');
        searchInput.addEventListener('input', WaSys.utils.debounce((e) => {
            this.search(table, e.target.value);
        }, 300));
    },
    
    // Search in table
    search: function(table, query) {
        const rows = table.querySelectorAll('tbody tr');
        const searchTerm = query.toLowerCase().trim();
        
        rows.forEach(row => {
            const text = row.textContent.toLowerCase();
            if (text.includes(searchTerm)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
        
        WaSys.emit('datatable:search', { table, query });
    },
    
    // Add sorting functionality
    addSorting: function(table) {
        const headers = table.querySelectorAll('thead th');
        
        headers.forEach((header, index) => {
            if (!header.classList.contains('no-sort')) {
                header.style.cursor = 'pointer';
                header.innerHTML += ' <i class="fas fa-sort sort-icon"></i>';
                
                header.addEventListener('click', () => {
                    this.sort(table, index, this.getSortDirection(header));
                });
            }
        });
    },
    
    // Sort table
    sort: function(table, columnIndex, direction) {
        const tbody = table.querySelector('tbody');
        const rows = Array.from(tbody.querySelectorAll('tr'));
        
        const sortedRows = rows.sort((a, b) => {
            const aText = a.cells[columnIndex].textContent.trim();
            const bText = b.cells[columnIndex].textContent.trim();
            
            // Try to parse as numbers
            const aNum = parseFloat(aText);
            const bNum = parseFloat(bText);
            
            let comparison = 0;
            
            if (!isNaN(aNum) && !isNaN(bNum)) {
                comparison = aNum - bNum;
            } else {
                comparison = aText.localeCompare(bText, 'ar');
            }
            
            return direction === 'desc' ? -comparison : comparison;
        });
        
        // Clear tbody
        tbody.innerHTML = '';
        
        // Add sorted rows
        sortedRows.forEach(row => tbody.appendChild(row));
        
        // Update sort icons
        this.updateSortIcons(table, columnIndex, direction);
        
        WaSys.emit('datatable:sort', { table, columnIndex, direction });
    },
    
    // Get sort direction
    getSortDirection: function(header) {
        const icon = header.querySelector('.sort-icon');
        if (icon.classList.contains('fa-sort-up')) {
            return 'desc';
        } else {
            return 'asc';
        }
    },
    
    // Update sort icons
    updateSortIcons: function(table, activeColumn, direction) {
        const headers = table.querySelectorAll('thead th');
        
        headers.forEach((header, index) => {
            const icon = header.querySelector('.sort-icon');
            if (icon) {
                icon.className = 'fas fa-sort sort-icon';
                
                if (index === activeColumn) {
                    icon.classList.remove('fa-sort');
                    icon.classList.add(direction === 'asc' ? 'fa-sort-up' : 'fa-sort-down');
                }
            }
        });
    },
    
    // Add pagination
    addPagination: function(wrapper, table, pageSize) {
        const paginationContainer = document.createElement('div');
        paginationContainer.className = 'datatable-pagination';
        wrapper.appendChild(paginationContainer);
        
        this.updatePagination(table, paginationContainer, pageSize);
    },
    
    // Update pagination
    updatePagination: function(table, container, pageSize) {
        const rows = Array.from(table.querySelectorAll('tbody tr')).filter(row => 
            row.style.display !== 'none'
        );
        
        const totalPages = Math.ceil(rows.length / pageSize);
        const currentPage = parseInt(container.dataset.currentPage) || 1;
        
        // Hide all rows
        rows.forEach(row => row.style.display = 'none');
        
        // Show current page rows
        const startIndex = (currentPage - 1) * pageSize;
        const endIndex = startIndex + pageSize;
        
        rows.slice(startIndex, endIndex).forEach(row => {
            row.style.display = '';
        });
        
        // Generate pagination HTML
        container.innerHTML = this.generatePaginationHTML(currentPage, totalPages);
        
        // Add event listeners
        container.querySelectorAll('.page-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                const page = parseInt(btn.dataset.page);
                container.dataset.currentPage = page;
                this.updatePagination(table, container, pageSize);
            });
        });
        
        WaSys.emit('datatable:paginate', { table, currentPage, totalPages });
    },
    
    // Generate pagination HTML
    generatePaginationHTML: function(currentPage, totalPages) {
        let html = '<div class="pagination-info">صفحة ' + currentPage + ' من ' + totalPages + '</div>';
        html += '<div class="pagination-controls">';
        
        // Previous button
        if (currentPage > 1) {
            html += `<button class="btn btn-sm page-btn" data-page="${currentPage - 1}">السابق</button>`;
        }
        
        // Page numbers
        for (let i = 1; i <= totalPages; i++) {
            if (i === currentPage) {
                html += `<button class="btn btn-sm btn-primary page-btn" data-page="${i}">${i}</button>`;
            } else if (i === 1 || i === totalPages || Math.abs(i - currentPage) <= 2) {
                html += `<button class="btn btn-sm page-btn" data-page="${i}">${i}</button>`;
            } else if (i === currentPage - 3 || i === currentPage + 3) {
                html += '<span class="pagination-ellipsis">...</span>';
            }
        }
        
        // Next button
        if (currentPage < totalPages) {
            html += `<button class="btn btn-sm page-btn" data-page="${currentPage + 1}">التالي</button>`;
        }
        
        html += '</div>';
        
        return html;
    }
};

/**
 * =====================================================
 * Initialization
 * =====================================================
 */
document.addEventListener('DOMContentLoaded', function() {
    // Initialize theme
    document.documentElement.setAttribute('data-theme', WaSys.config.theme);
    
    // Global click handlers
    document.addEventListener('click', function(e) {
        // Close dropdowns when clicking outside
        if (!e.target.closest('.dropdown')) {
            WaSys.ui.closeAllDropdowns();
        }
        
        // Modal close buttons
        if (e.target.matches('.modal-close, .modal-backdrop')) {
            const modal = e.target.closest('.modal');
            if (modal) {
                WaSys.ui.hideModal(modal.id);
            }
        }
        
        // Dropdown toggles
        if (e.target.matches('.dropdown-toggle') || e.target.closest('.dropdown-toggle')) {
            e.preventDefault();
            const toggle = e.target.closest('.dropdown-toggle');
            const dropdown = toggle.nextElementSibling;
            if (dropdown && dropdown.classList.contains('dropdown-menu')) {
                dropdown.classList.toggle('show');
            }
        }
    });
    
    // Keyboard handlers
    document.addEventListener('keydown', function(e) {
        // Escape key closes modals and dropdowns
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal.show').forEach(modal => {
                WaSys.ui.hideModal(modal.id);
            });
            WaSys.ui.closeAllDropdowns();
        }
    });
    
    // Form validation on submit
    document.addEventListener('submit', function(e) {
        const form = e.target;
        
        if (form.hasAttribute('data-validate')) {
            e.preventDefault();
            
            if (WaSys.forms.validate(form)) {
                const endpoint = form.getAttribute('action');
                const redirect = form.getAttribute('data-redirect');
                const reset = form.hasAttribute('data-reset');
                
                WaSys.forms.submit(form, endpoint, { redirect, reset })
                    .then(response => {
                        if (response.success) {
                            showToast('success', 'نجح الحفظ', response.message || 'تم حفظ البيانات بنجاح');
                        } else {
                            showToast('error', 'خطأ', response.message || 'حدث خطأ أثناء الحفظ');
                        }
                    })
                    .catch(error => {
                        showToast('error', 'خطأ', 'حدث خطأ في الشبكة');
                        console.error('Form submission error:', error);
                    });
            }
        }
    });
    
    // File input handlers
    document.addEventListener('change', function(e) {
        if (e.target.type === 'file') {
            WaSys.upload.handleFiles(e.target);
        }
    });
    
    // Auto-initialize data tables
    document.querySelectorAll('.datatable').forEach(table => {
        WaSys.datatable.init(table.id);
    });
    
    // Performance monitoring
    const perfStart = performance.now();
    window.addEventListener('load', function() {
        const loadTime = Math.round(performance.now() - perfStart);
        console.log(`WaSys loaded in ${loadTime}ms`);
        WaSys.emit('app:loaded', { loadTime });
    });
    
    // Emit ready event
    WaSys.emit('app:ready');
});

// Export toast function globally
window.showToast = showToast;

// Export to global scope
window.WaSys = WaSys;