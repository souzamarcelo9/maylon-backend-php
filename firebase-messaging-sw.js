importScripts('https://www.gstatic.com/firebasejs/8.3.2/firebase-app.js');
importScripts('https://www.gstatic.com/firebasejs/8.3.2/firebase-messaging.js');

firebase.initializeApp({
    apiKey: "AIzaSyDACquWGkhN4G7k6TaXrhhN0zL0_KCTjfM",
    authDomain: "maylon-4e09e.firebaseapp.com",
    projectId: "maylon-4e09e",
    storageBucket: "maylon-4e09e.firebasestorage.app",
    messagingSenderId: "834343650597",
    appId: "1:834343650597:web:64f64c16af37b4b67a46cc",
    measurementId: "G-JPVVLMD1Y5"
});

const messaging = firebase.messaging();
messaging.setBackgroundMessageHandler(function (payload) {
    return self.registration.showNotification(payload.data.title, {
        body: payload.data.body ? payload.data.body : '',
        icon: payload.data.icon ? payload.data.icon : ''
    });
});