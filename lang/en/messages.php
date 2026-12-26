<?php

return [
    // ---- General / errors
    'success' => 'Operation completed successfully',
    'validation_failed' => 'The given data is invalid',
    'unauthenticated' => 'You must be logged in to continue.',
    'forbidden' => 'You are not allowed to perform this action',
    'not_found' => 'The requested resource was not found',
    'method_not_allowed' => 'This request method is not allowed',
    'too_many_requests' => 'Too many attempts, please try again later',
    'server_error' => 'An unexpected error occurred, please try again later',

    // ---- Auth & profile
    'registered' => 'Account created successfully',
    'logged_in' => 'Logged in successfully',
    'logged_out' => 'Logged out successfully',
    'invalid_credentials' => 'Invalid phone number or password',
    'profile_updated' => 'Profile updated successfully',
    'language_updated' => 'Language updated successfully',
    'password_changed' => 'Password changed successfully',
    'current_password_incorrect' => 'The current password is incorrect',
    'phone_invalid' => 'The phone number is invalid, it must contain 8 to 15 digits',
    'phone_taken' => 'This phone number is already registered',

    // ---- Catalog
    'category_not_found' => 'Category not found',
    'book_not_found' => 'Book not found',

    // ---- Favorites
    'favorite_added' => 'Book added to favorites',
    'favorite_exists' => 'Book is already in your favorites',
    'favorite_removed' => 'Book removed from favorites',
    'favorite_not_found' => 'Book is not in your favorites',

    // ---- Borrowing requests
    'borrowing_request_created' => 'Borrowing request submitted successfully',
    'borrowing_request_not_found' => 'Borrowing request not found',
    'book_unavailable' => 'The book ":title" is currently unavailable',
    'request_state_conflict' => 'This action cannot be performed on the request in its current state',

    // ---- Inventory
    'inventory_total_below_minimum' => 'The total quantity cannot be below :minimum (reserved + borrowed)',
];
