# API Versioning Setup Guide

## Overview

The project follows API versioning to ensure backward compatibility and scalability. Each version of the API is isolated into its respective folder structure, including controllers, services, traits, jobs, and events. This approach enables seamless management of multiple versions without affecting existing functionality.

---

## Folder Structure

Below is the folder structure reflecting multiple versions:

```
app/
├── Http/
│   ├── Controllers/
│   │   ├── api/
│   │   │   ├── v1/
│   │   │   │   ├── AuthController.php
│   │   │   │   ├── UserController.php
│   │   │   │   └── ...
│   │   │   ├── v7/
│   │   │   │   ├── AuthController.php
│   │   │   │   ├── UserController.php
│   │   │   │   └── ...
│   │   │   ├── v8/
│   │   │   │   ├── AuthController.php
│   │   │   │   ├── UserController.php
│   │   │   │   └── ...
├── Services/
│   ├── v1/
│   │   ├── UserService.php
│   │   ├── ProductService.php
│   │   └── ...
│   ├── v7/
│   │   ├── UserService.php
│   │   ├── ProductService.php
│   │   └── ...
│   ├── v8/
│   │   ├── UserService.php
│   │   ├── ProductService.php
│   │   └── ...
├── Jobs/
│   ├── v1/
│   │   ├── SendEmailJob.php
│   │   ├── ProcessOrderJob.php
│   │   └── ...
│   ├── v7/
│   │   ├── SendEmailJob.php
│   │   ├── ProcessOrderJob.php
│   │   └── ...
│   ├── v8/
│   │   ├── SendEmailJob.php
│   │   ├── ProcessOrderJob.php
│   │   └── ...
├── Events/
│   ├── v1/
│   │   ├── UserRegistered.php
│   │   ├── OrderPlaced.php
│   │   └── ...
│   ├── v7/
│   │   ├── UserRegistered.php
│   │   ├── OrderPlaced.php
│   │   └── ...
│   ├── v8/
│   │   ├── UserRegistered.php
│   │   ├── OrderPlaced.php
│   │   └── ...
routes/
├── api.php
└── api/
    ├── v1.php
    ├── v7.php
    ├── v8.php
```

---

## Steps to Add a New API Version

### 1. Add the Version to `$apiVersions`
Update the `$apiVersions` array in the `mapApiVersionedRoutes` method of the `RouteServiceProvider` to include the new version:
```php
$apiVersions = ['v1', 'v7', 'v8', 'v9']; // Add 'v9' for the new version
```

### 2. Create a Route File
Create a new route file for the version in the `routes/api/` directory:
```bash
touch routes/api/v9.php
```

### 3. Define Routes in the New File
Add routes specific to the new version in `routes/api/v9.php`. Use the appropriate controllers for the version.

### 4. Create Versioned Controllers
Create a new folder for the versioned controllers:
```bash
mkdir -p app/Http/Controllers/api/v9
```
Add controllers for the new version under `app/Http/Controllers/api/v9`.

### 5. Create Versioned Services, Jobs, and Events
- Add services for the new version under `app/Services/v9/`.
- Add jobs for the new version under `app/Jobs/v9/`.
- Add events for the new version under `app/Events/v9/`.

### 6. Test the New Version
Access the new versioned routes (e.g., `http://localhost/api/v9/users`) to ensure they work as expected.

---

## Example Usage

### Accessing Versioned APIs
- Version 1: `http://localhost/api/v1/users`
- Version 7: `http://localhost/api/v7/users`
- Version 8: `http://localhost/api/v8/users`
- Version 9: `http://localhost/api/v9/users`

---

## Best Practices

1. **Isolate Changes**:
   - Ensure that all changes and updates remain confined to the respective versioned folders to prevent conflicts.

2. **Test Extensively**:
   - Test each version thoroughly to identify and address any breaking changes before deployment.

3. **Maintain Documentation**:
   - Keep track of changes in each version to ensure smooth maintenance and easy debugging.

---

## Notes

- Always document changes and updates for each version.
- Make sure to test all versions using Postman or other API testing tools.
- Follow consistent coding practices across all versions to maintain uniformity.