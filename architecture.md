# File Manager PHP Script - Architecture and Workflow

## Overview
This PHP script implements a web-based file manager with authentication, file operations, and security features. It provides a simple interface for managing files and directories within a specified base directory.

## Architecture

### Core Components
1. **Authentication System**
   - Session-based login with hardcoded credentials
   - CSRF protection for all POST operations
   - Secure session configuration

2. **File Operations**
   - Upload files with size validation
   - Download files with security checks
   - Create and delete directories
   - Rename files and directories
   - List directory contents with pagination

3. **Security Features**
   - Path sanitization to prevent directory traversal
   - Input validation and trimming
   - CSRF token validation
   - File size limits
   - Logging of all operations

4. **User Interface**
   - Responsive HTML design
   - JavaScript for interactive elements
   - Breadcrumb navigation
   - Pagination for large directories

## Workflow

### Authentication Flow
1. User accesses the script
2. If not logged in, login form is displayed
3. Upon successful login, session is created
4. Main file manager interface is shown

### File Operations Flow
1. User navigates to a directory via GET parameter
2. Directory contents are listed with pagination
3. User can perform actions:
   - Upload files via POST
   - Create directories via POST
   - Download files via GET
   - Rename items via POST with confirmation
   - Delete items via POST with confirmation
4. All actions are logged and validated for security

### Security Workflow
1. All user inputs are trimmed and sanitized
2. Paths are validated against base directory
3. CSRF tokens are generated and validated
4. File operations check permissions and existence
5. All actions are logged with timestamps and IP addresses

## Key Functions

- `generate_csrf_token()`: Creates secure random tokens
- `validate_csrf_token()`: Verifies tokens using hash_equals
- `sanitize_path()`: Prevents directory traversal attacks
- `log_action()`: Records all user actions

## Configuration
- Base directory: `./files`
- Max file size: 30MB
- Session settings: httponly cookies
- Character encoding: UTF-8

## Security Considerations
- No hardcoded credentials in production
- HTTPS recommended for secure cookie transmission
- Regular log review for suspicious activity
- File permissions should be properly configured