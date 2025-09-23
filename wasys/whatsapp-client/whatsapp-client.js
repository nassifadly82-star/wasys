/**
 * =====================================================
 * WaSys - WhatsApp Web Client
 * =====================================================
 * عميل WhatsApp Web الرئيسي مع جميع الوظائف المتقدمة
 * 
 * @version 1.0.0
 * @author WaSys Development Team
 * =====================================================
 */

const { Client, LocalAuth, MessageMedia } = require('whatsapp-web.js');
const qrcode = require('qrcode');
const fs = require('fs').promises;
const path = require('path');
const cron = require('node-cron');
const winston = require('winston');
const moment = require('moment');
const axios = require('axios');
require('dotenv').config();

// Configuration
const CONFIG = {
    session: {
        path: process.env.SESSION_PATH || '../sessions/whatsapp/',
        name: 'main_session'
    },
    api: {
        endpoint: process.env.API_ENDPOINT || 'http://localhost/api',
        webhook: process.env.WEBHOOK_URL || null
    },
    paths: {
        requests: '../temp/requests/',
        responses: '../temp/responses/',
        incoming: '../temp/incoming/',
        qr: '../temp/qr/',
        media: '../uploads/',
        logs: '../logs/'
    },
    limits: {
        maxRetries: parseInt(process.env.MAX_RETRIES) || 3,
        retryDelay: parseInt(process.env.RETRY_DELAY) || 5000,
        qrTimeout: parseInt(process.env.QR_TIMEOUT) || 60000,
        maxMediaSize: 64 * 1024 * 1024, // 64MB
        requestTimeout: 30000
    },
    features: {
        autoReconnect: true,
        qrRegeneration: true,
        messageQueue: true,
        mediaDownload: true,
        webhooks: true,
        healthCheck: true
    }
};

// Logger setup
const logger = winston.createLogger({
    level: process.env.LOG_LEVEL || 'info',
    format: winston.format.combine(
        winston.format.timestamp(),
        winston.format.errors({ stack: true }),
        winston.format.json()
    ),
    defaultMeta: { service: 'whatsapp-client' },
    transports: [
        new winston.transports.File({ 
            filename: path.join(CONFIG.paths.logs, 'error.log'), 
            level: 'error' 
        }),
        new winston.transports.File({ 
            filename: path.join(CONFIG.paths.logs, 'whatsapp.log') 
        }),
        new winston.transports.Console({
            format: winston.format.simple(),
            silent: process.env.LOG_TO_CONSOLE === 'false'
        })
    ]
});

// Global state
let client = null;
let clientReady = false;
let qrString = null;
let reconnectAttempts = 0;
let messageQueue = [];
let isProcessingQueue = false;
let healthStatus = {
    status: 'starting',
    lastSeen: null,
    errors: [],
    stats: {
        messagesProcessed: 0,
        messagesSent: 0,
        messagesReceived: 0,
        errors: 0,
        uptime: Date.now()
    }
};

/**
 * Initialize WhatsApp client
 */
async function initializeClient() {
    try {
        logger.info('Initializing WhatsApp client...');
        
        // Ensure directories exist
        await ensureDirectories();
        
        // Initialize client with LocalAuth
        client = new Client({
            authStrategy: new LocalAuth({
                clientId: CONFIG.session.name,
                dataPath: CONFIG.session.path
            }),
            puppeteer: {
                headless: true,
                args: [
                    '--no-sandbox',
                    '--disable-setuid-sandbox',
                    '--disable-dev-shm-usage',
                    '--disable-accelerated-2d-canvas',
                    '--no-first-run',
                    '--no-zygote',
                    '--single-process',
                    '--disable-gpu'
                ]
            },
            webVersionCache: {
                type: 'remote',
                remotePath: 'https://raw.githubusercontent.com/wppconnect-team/wa-version/main/html/2.2412.54.html'
            }
        });
        
        // Set up event listeners
        setupEventListeners();
        
        // Initialize client
        await client.initialize();
        
        logger.info('WhatsApp client initialized successfully');
        
    } catch (error) {
        logger.error('Failed to initialize WhatsApp client:', error);
        healthStatus.status = 'error';
        healthStatus.errors.push({
            message: error.message,
            timestamp: new Date(),
            type: 'initialization'
        });
        
        // Retry after delay
        setTimeout(() => {
            if (reconnectAttempts < CONFIG.limits.maxRetries) {
                reconnectAttempts++;
                logger.info(`Retrying initialization (${reconnectAttempts}/${CONFIG.limits.maxRetries})...`);
                initializeClient();
            } else {
                logger.error('Max retry attempts reached. Client initialization failed.');
                process.exit(1);
            }
        }, CONFIG.limits.retryDelay);
    }
}

/**
 * Setup event listeners
 */
function setupEventListeners() {
    // QR Code generation
    client.on('qr', async (qr) => {
        try {
            logger.info('QR Code received, generating image...');
            qrString = qr;
            
            // Generate QR code image
            const qrCodeImage = await qrcode.toDataURL(qr);
            const qrPath = path.join(CONFIG.paths.qr, 'qr-code.png');
            
            // Save QR code as base64
            const base64Data = qrCodeImage.replace(/^data:image\/png;base64,/, '');
            await fs.writeFile(qrPath, base64Data, 'base64');
            
            // Update database
            await updateSessionStatus('qr_ready', qr);
            
            // Send webhook if configured
            if (CONFIG.api.webhook) {
                await sendWebhook('qr_generated', { qr, qr_image: qrCodeImage });
            }
            
            logger.info('QR Code generated and saved');
            
        } catch (error) {
            logger.error('Error handling QR code:', error);
        }
    });
    
    // Client ready
    client.on('ready', async () => {
        try {
            logger.info('WhatsApp client is ready!');
            clientReady = true;
            reconnectAttempts = 0;
            healthStatus.status = 'connected';
            healthStatus.lastSeen = new Date();
            
            // Get client info
            const clientInfo = client.info;
            logger.info(`Client connected as: ${clientInfo.pushname} (${clientInfo.wid.user})`);
            
            // Update database
            await updateSessionStatus('connected', null, clientInfo);
            
            // Send webhook
            if (CONFIG.api.webhook) {
                await sendWebhook('client_ready', { client_info: clientInfo });
            }
            
            // Start processing queue
            if (CONFIG.features.messageQueue) {
                startQueueProcessor();
            }
            
            // Clean up QR code
            qrString = null;
            try {
                await fs.unlink(path.join(CONFIG.paths.qr, 'qr-code.png'));
            } catch (e) {
                // Ignore if file doesn't exist
            }
            
        } catch (error) {
            logger.error('Error in ready event:', error);
        }
    });
    
    // Authentication success
    client.on('authenticated', () => {
        logger.info('Authentication successful');
        healthStatus.status = 'authenticated';
    });
    
    // Authentication failure
    client.on('auth_failure', async (msg) => {
        logger.error('Authentication failed:', msg);
        healthStatus.status = 'auth_failed';
        healthStatus.errors.push({
            message: `Authentication failed: ${msg}`,
            timestamp: new Date(),
            type: 'authentication'
        });
        
        await updateSessionStatus('auth_failed', null);
        
        if (CONFIG.api.webhook) {
            await sendWebhook('auth_failure', { message: msg });
        }
    });
    
    // Disconnected
    client.on('disconnected', async (reason) => {
        logger.warn('Client disconnected:', reason);
        clientReady = false;
        healthStatus.status = 'disconnected';
        healthStatus.errors.push({
            message: `Disconnected: ${reason}`,
            timestamp: new Date(),
            type: 'disconnection'
        });
        
        await updateSessionStatus('disconnected', null);
        
        if (CONFIG.api.webhook) {
            await sendWebhook('disconnected', { reason });
        }
        
        // Auto-reconnect if enabled
        if (CONFIG.features.autoReconnect && reason !== 'LOGOUT') {
            setTimeout(() => {
                if (reconnectAttempts < CONFIG.limits.maxRetries) {
                    reconnectAttempts++;
                    logger.info(`Attempting to reconnect (${reconnectAttempts}/${CONFIG.limits.maxRetries})...`);
                    initializeClient();
                }
            }, CONFIG.limits.retryDelay);
        }
    });
    
    // Incoming messages
    client.on('message', async (message) => {
        try {
            await handleIncomingMessage(message);
        } catch (error) {
            logger.error('Error handling incoming message:', error);
            healthStatus.stats.errors++;
        }
    });
    
    // Message acknowledgment
    client.on('message_ack', async (message, ack) => {
        try {
            await handleMessageAck(message, ack);
        } catch (error) {
            logger.error('Error handling message ack:', error);
        }
    });
    
    // Group join
    client.on('group_join', async (notification) => {
        logger.info('User joined group:', notification);
    });
    
    // Group leave
    client.on('group_leave', async (notification) => {
        logger.info('User left group:', notification);
    });
    
    // Loading screen
    client.on('loading_screen', (percent, message) => {
        logger.info(`Loading: ${percent}% - ${message}`);
    });
}

/**
 * Handle incoming messages
 */
async function handleIncomingMessage(message) {
    try {
        logger.info(`Incoming message from ${message.from}: ${message.body}`);
        healthStatus.stats.messagesReceived++;
        
        // Get contact info
        const contact = await message.getContact();
        const chat = await message.getChat();
        
        // Prepare message data
        const messageData = {
            id: message.id._serialized,
            from: message.from,
            to: message.to,
            body: message.body,
            type: message.type,
            timestamp: message.timestamp,
            isForwarded: message.isForwarded,
            isGroup: chat.isGroup,
            groupName: chat.isGroup ? chat.name : null,
            contact: {
                name: contact.name || contact.pushname,
                number: contact.number,
                isMyContact: contact.isMyContact
            }
        };
        
        // Handle media messages
        if (message.hasMedia) {
            const media = await message.downloadMedia();
            if (media) {
                const mediaPath = await saveMedia(media, message.id._serialized);
                messageData.media = {
                    mimetype: media.mimetype,
                    filename: media.filename,
                    path: mediaPath,
                    size: media.data.length
                };
            }
        }
        
        // Save to file for PHP processing
        const incomingPath = path.join(CONFIG.paths.incoming, `${message.id._serialized}.json`);
        await fs.writeFile(incomingPath, JSON.stringify(messageData, null, 2));
        
        // Send webhook
        if (CONFIG.api.webhook) {
            await sendWebhook('message_received', messageData);
        }
        
        // Update database via API
        await updateMessageInDatabase(messageData);
        
    } catch (error) {
        logger.error('Error processing incoming message:', error);
        throw error;
    }
}

/**
 * Handle message acknowledgment
 */
async function handleMessageAck(message, ack) {
    try {
        const ackStatus = ['error', 'pending', 'sent', 'received', 'read'][ack] || 'unknown';
        
        logger.info(`Message ${message.id._serialized} status: ${ackStatus}`);
        
        // Update message status in database
        await updateMessageStatus(message.id._serialized, ackStatus);
        
        // Send webhook
        if (CONFIG.api.webhook) {
            await sendWebhook('message_ack', {
                message_id: message.id._serialized,
                status: ackStatus,
                timestamp: new Date()
            });
        }
        
    } catch (error) {
        logger.error('Error handling message ack:', error);
        throw error;
    }
}

/**
 * Process message queue
 */
async function startQueueProcessor() {
    if (isProcessingQueue) return;
    
    isProcessingQueue = true;
    logger.info('Starting message queue processor...');
    
    // Process requests every 2 seconds
    setInterval(async () => {
        if (!clientReady) return;
        
        try {
            await processRequestsQueue();
        } catch (error) {
            logger.error('Error processing queue:', error);
        }
    }, 2000);
}

/**
 * Process pending requests
 */
async function processRequestsQueue() {
    try {
        // Read request files
        const requestFiles = await fs.readdir(CONFIG.paths.requests);
        const jsonFiles = requestFiles.filter(file => file.endsWith('.json'));
        
        for (const file of jsonFiles) {
            try {
                const requestPath = path.join(CONFIG.paths.requests, file);
                const requestData = JSON.parse(await fs.readFile(requestPath, 'utf8'));
                
                // Process request
                const result = await processRequest(requestData);
                
                // Save response
                const responsePath = path.join(CONFIG.paths.responses, file);
                await fs.writeFile(responsePath, JSON.stringify(result, null, 2));
                
                // Remove request file
                await fs.unlink(requestPath);
                
                logger.info(`Processed request: ${file}`);
                healthStatus.stats.messagesProcessed++;
                
            } catch (error) {
                logger.error(`Error processing request ${file}:`, error);
                
                // Move to error folder
                const errorPath = path.join(CONFIG.paths.requests, 'errors', file);
                await fs.rename(path.join(CONFIG.paths.requests, file), errorPath);
                
                healthStatus.stats.errors++;
            }
        }
        
    } catch (error) {
        logger.error('Error reading requests queue:', error);
    }
}

/**
 * Process individual request
 */
async function processRequest(request) {
    try {
        const { action, data } = request;
        
        switch (action) {
            case 'send_message':
                return await sendMessage(data);
            case 'send_media':
                return await sendMediaMessage(data);
            case 'get_contacts':
                return await getContacts();
            case 'get_chats':
                return await getChats();
            case 'get_groups':
                return await getGroups();
            case 'create_group':
                return await createGroup(data);
            case 'add_to_group':
                return await addToGroup(data);
            case 'remove_from_group':
                return await removeFromGroup(data);
            case 'get_profile_picture':
                return await getProfilePicture(data);
            case 'set_status':
                return await setStatus(data);
            default:
                throw new Error(`Unknown action: ${action}`);
        }
        
    } catch (error) {
        logger.error('Error processing request:', error);
        return {
            success: false,
            error: error.message,
            timestamp: new Date()
        };
    }
}

/**
 * Send text message
 */
async function sendMessage(data) {
    try {
        const { phone, message, options = {} } = data;
        
        if (!phone || !message) {
            throw new Error('Phone and message are required');
        }
        
        // Format phone number
        const chatId = formatPhoneNumber(phone);
        
        // Check if number exists on WhatsApp
        const isRegistered = await client.isRegisteredUser(chatId);
        if (!isRegistered) {
            throw new Error('Phone number is not registered on WhatsApp');
        }
        
        // Send message
        const sentMessage = await client.sendMessage(chatId, message, options);
        
        logger.info(`Message sent to ${phone}: ${message.substring(0, 50)}...`);
        healthStatus.stats.messagesSent++;
        
        return {
            success: true,
            message_id: sentMessage.id._serialized,
            phone: phone,
            message: message,
            timestamp: new Date()
        };
        
    } catch (error) {
        logger.error('Error sending message:', error);
        throw error;
    }
}

/**
 * Send media message
 */
async function sendMediaMessage(data) {
    try {
        const { phone, media_path, caption, options = {} } = data;
        
        if (!phone || !media_path) {
            throw new Error('Phone and media path are required');
        }
        
        // Format phone number
        const chatId = formatPhoneNumber(phone);
        
        // Check if number exists on WhatsApp
        const isRegistered = await client.isRegisteredUser(chatId);
        if (!isRegistered) {
            throw new Error('Phone number is not registered on WhatsApp');
        }
        
        // Create media object
        const media = MessageMedia.fromFilePath(media_path);
        
        // Add caption if provided
        if (caption) {
            options.caption = caption;
        }
        
        // Send media
        const sentMessage = await client.sendMessage(chatId, media, options);
        
        logger.info(`Media sent to ${phone}: ${media_path}`);
        healthStatus.stats.messagesSent++;
        
        return {
            success: true,
            message_id: sentMessage.id._serialized,
            phone: phone,
            media_path: media_path,
            caption: caption,
            timestamp: new Date()
        };
        
    } catch (error) {
        logger.error('Error sending media:', error);
        throw error;
    }
}

/**
 * Get contacts
 */
async function getContacts() {
    try {
        const contacts = await client.getContacts();
        
        const formattedContacts = contacts.map(contact => ({
            id: contact.id._serialized,
            name: contact.name || contact.pushname,
            number: contact.number,
            isMyContact: contact.isMyContact,
            isUser: contact.isUser,
            isGroup: contact.isGroup,
            profilePicUrl: contact.profilePicUrl
        }));
        
        return {
            success: true,
            contacts: formattedContacts,
            count: formattedContacts.length,
            timestamp: new Date()
        };
        
    } catch (error) {
        logger.error('Error getting contacts:', error);
        throw error;
    }
}

/**
 * Get chats
 */
async function getChats() {
    try {
        const chats = await client.getChats();
        
        const formattedChats = chats.map(chat => ({
            id: chat.id._serialized,
            name: chat.name,
            isGroup: chat.isGroup,
            isReadOnly: chat.isReadOnly,
            unreadCount: chat.unreadCount,
            timestamp: chat.timestamp,
            lastMessage: chat.lastMessage ? {
                body: chat.lastMessage.body,
                type: chat.lastMessage.type,
                timestamp: chat.lastMessage.timestamp
            } : null
        }));
        
        return {
            success: true,
            chats: formattedChats,
            count: formattedChats.length,
            timestamp: new Date()
        };
        
    } catch (error) {
        logger.error('Error getting chats:', error);
        throw error;
    }
}

/**
 * Save media file
 */
async function saveMedia(media, messageId) {
    try {
        const timestamp = moment().format('YYYY-MM-DD');
        const extension = media.mimetype.split('/')[1] || 'bin';
        const filename = `${messageId}_${Date.now()}.${extension}`;
        const mediaDir = path.join(CONFIG.paths.media, 'incoming', timestamp);
        
        // Ensure directory exists
        await fs.mkdir(mediaDir, { recursive: true });
        
        const filePath = path.join(mediaDir, filename);
        await fs.writeFile(filePath, media.data, 'base64');
        
        logger.info(`Media saved: ${filePath}`);
        return filePath;
        
    } catch (error) {
        logger.error('Error saving media:', error);
        throw error;
    }
}

/**
 * Update session status in database
 */
async function updateSessionStatus(status, qrCode = null, clientInfo = null) {
    try {
        const data = {
            session_name: CONFIG.session.name,
            status: status,
            qr_code: qrCode,
            client_info: clientInfo,
            last_seen: new Date()
        };
        
        await axios.post(`${CONFIG.api.endpoint}/whatsapp.php?action=update_session`, data, {
            timeout: CONFIG.limits.requestTimeout,
            headers: {
                'Content-Type': 'application/json'
            }
        });
        
    } catch (error) {
        logger.error('Error updating session status:', error);
    }
}

/**
 * Update message status in database
 */
async function updateMessageStatus(messageId, status) {
    try {
        const data = {
            message_id: messageId,
            status: status,
            timestamp: new Date()
        };
        
        await axios.post(`${CONFIG.api.endpoint}/whatsapp.php?action=update_message_status`, data, {
            timeout: CONFIG.limits.requestTimeout,
            headers: {
                'Content-Type': 'application/json'
            }
        });
        
    } catch (error) {
        logger.error('Error updating message status:', error);
    }
}

/**
 * Update message in database
 */
async function updateMessageInDatabase(messageData) {
    try {
        await axios.post(`${CONFIG.api.endpoint}/whatsapp.php?action=incoming_message`, messageData, {
            timeout: CONFIG.limits.requestTimeout,
            headers: {
                'Content-Type': 'application/json'
            }
        });
        
    } catch (error) {
        logger.error('Error updating message in database:', error);
    }
}

/**
 * Send webhook notification
 */
async function sendWebhook(event, data) {
    try {
        if (!CONFIG.api.webhook) return;
        
        const payload = {
            event: event,
            data: data,
            timestamp: new Date(),
            client_id: CONFIG.session.name
        };
        
        await axios.post(CONFIG.api.webhook, payload, {
            timeout: CONFIG.limits.requestTimeout,
            headers: {
                'Content-Type': 'application/json',
                'User-Agent': 'WaSys-WhatsApp-Client/1.0'
            }
        });
        
    } catch (error) {
        logger.error('Error sending webhook:', error);
    }
}

/**
 * Format phone number for WhatsApp
 */
function formatPhoneNumber(phone) {
    // Remove all non-digit characters
    phone = phone.replace(/\D/g, '');
    
    // Saudi number formatting
    if (phone.startsWith('966')) {
        return phone + '@c.us';
    } else if (phone.startsWith('05')) {
        return '966' + phone.substring(1) + '@c.us';
    } else if (phone.startsWith('5') && phone.length === 9) {
        return '966' + phone + '@c.us';
    }
    
    // Default: assume it's already formatted correctly
    return phone + '@c.us';
}

/**
 * Ensure required directories exist
 */
async function ensureDirectories() {
    const dirs = [
        CONFIG.paths.requests,
        CONFIG.paths.responses,
        CONFIG.paths.incoming,
        CONFIG.paths.qr,
        CONFIG.paths.media,
        CONFIG.paths.logs,
        path.join(CONFIG.paths.requests, 'errors'),
        path.join(CONFIG.paths.media, 'incoming'),
        path.join(CONFIG.paths.media, 'outgoing')
    ];
    
    for (const dir of dirs) {
        try {
            await fs.mkdir(dir, { recursive: true });
        } catch (error) {
            if (error.code !== 'EEXIST') {
                logger.error(`Error creating directory ${dir}:`, error);
            }
        }
    }
}

/**
 * Health check endpoint
 */
function startHealthCheck() {
    const express = require('express');
    const app = express();
    const port = process.env.HEALTH_CHECK_PORT || 3001;
    
    app.get('/health', (req, res) => {
        const uptime = Date.now() - healthStatus.stats.uptime;
        
        res.json({
            status: healthStatus.status,
            uptime: uptime,
            uptime_formatted: moment.duration(uptime).humanize(),
            client_ready: clientReady,
            last_seen: healthStatus.lastSeen,
            stats: healthStatus.stats,
            errors: healthStatus.errors.slice(-10), // Last 10 errors
            timestamp: new Date()
        });
    });
    
    app.listen(port, () => {
        logger.info(`Health check server running on port ${port}`);
    });
}

/**
 * Cleanup on exit
 */
function setupCleanup() {
    process.on('SIGINT', async () => {
        logger.info('Received SIGINT, cleaning up...');
        
        if (client) {
            await client.destroy();
        }
        
        process.exit(0);
    });
    
    process.on('SIGTERM', async () => {
        logger.info('Received SIGTERM, cleaning up...');
        
        if (client) {
            await client.destroy();
        }
        
        process.exit(0);
    });
    
    process.on('uncaughtException', (error) => {
        logger.error('Uncaught exception:', error);
        healthStatus.stats.errors++;
        healthStatus.errors.push({
            message: error.message,
            stack: error.stack,
            timestamp: new Date(),
            type: 'uncaught_exception'
        });
    });
    
    process.on('unhandledRejection', (reason, promise) => {
        logger.error('Unhandled rejection at:', promise, 'reason:', reason);
        healthStatus.stats.errors++;
        healthStatus.errors.push({
            message: String(reason),
            timestamp: new Date(),
            type: 'unhandled_rejection'
        });
    });
}

/**
 * Scheduled tasks
 */
function setupScheduledTasks() {
    // Health status update every minute
    cron.schedule('* * * * *', async () => {
        if (clientReady) {
            healthStatus.lastSeen = new Date();
            await updateSessionStatus('connected');
        }
    });
    
    // Cleanup old files every hour
    cron.schedule('0 * * * *', async () => {
        await cleanupOldFiles();
    });
    
    // Error log cleanup daily at 2 AM
    cron.schedule('0 2 * * *', async () => {
        healthStatus.errors = healthStatus.errors.slice(-50); // Keep last 50 errors
    });
}

/**
 * Cleanup old files
 */
async function cleanupOldFiles() {
    try {
        const dirs = [CONFIG.paths.responses, CONFIG.paths.incoming];
        const maxAge = 24 * 60 * 60 * 1000; // 24 hours
        
        for (const dir of dirs) {
            try {
                const files = await fs.readdir(dir);
                
                for (const file of files) {
                    const filePath = path.join(dir, file);
                    const stats = await fs.stat(filePath);
                    
                    if (Date.now() - stats.mtime.getTime() > maxAge) {
                        await fs.unlink(filePath);
                        logger.info(`Cleaned up old file: ${filePath}`);
                    }
                }
            } catch (error) {
                logger.error(`Error cleaning directory ${dir}:`, error);
            }
        }
    } catch (error) {
        logger.error('Error in cleanup task:', error);
    }
}

/**
 * Main function
 */
async function main() {
    try {
        logger.info('Starting WaSys WhatsApp Client...');
        logger.info(`Node.js version: ${process.version}`);
        logger.info(`Environment: ${process.env.NODE_ENV || 'development'}`);
        
        // Setup
        setupCleanup();
        setupScheduledTasks();
        
        // Start health check server
        if (CONFIG.features.healthCheck) {
            startHealthCheck();
        }
        
        // Initialize client
        await initializeClient();
        
    } catch (error) {
        logger.error('Fatal error in main function:', error);
        process.exit(1);
    }
}

// Start the application
if (require.main === module) {
    main().catch((error) => {
        logger.error('Fatal error:', error);
        process.exit(1);
    });
}

module.exports = {
    initializeClient,
    sendMessage,
    sendMediaMessage,
    getContacts,
    getChats,
    healthStatus
};