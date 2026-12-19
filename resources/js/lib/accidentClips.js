// Generated from outputs/accident/tiles_web (scripts/accident/inference_tiles.py, x3d_tiles_best.pt).
// Pre-computed results: the browser only replays the clip and draws the boxes.
export const accidentClips = [
    {
        "id": "test1",
        "title": "Tai nạn giao lộ · test1",
        "expected": "accident",
        "src": "/media/accident-test1.mp4",
        "poster": "/media/accident-test1.jpg",
        "duration": 30,
        "width": 1080,
        "height": 720,
        "fps": 14.96,
        "alarms": [
            {
                "t": 7,
                "firstHit": 4,
                "score": 0.987,
                "box": [
                    360,
                    240,
                    600,
                    480
                ]
            },
            {
                "t": 29,
                "firstHit": 26,
                "score": 0.972,
                "box": [
                    600,
                    120,
                    840,
                    360
                ]
            }
        ]
    },
    {
        "id": "test3",
        "title": "Tai nạn giao lộ · test3",
        "expected": "accident",
        "src": "/media/accident-test3.mp4",
        "poster": "/media/accident-test3.jpg",
        "duration": 29.9,
        "width": 1920,
        "height": 1080,
        "fps": 15.88,
        "alarms": [
            {
                "t": 9,
                "firstHit": 6,
                "score": 0.982,
                "box": [
                    1213,
                    180,
                    1573,
                    540
                ]
            }
        ]
    },
    {
        "id": "test4",
        "title": "Tai nạn giao lộ · test4",
        "expected": "accident",
        "src": "/media/accident-test4.mp4",
        "poster": "/media/accident-test4.jpg",
        "duration": 30,
        "width": 1280,
        "height": 720,
        "fps": 24.3,
        "alarms": [
            {
                "t": 7,
                "firstHit": 4,
                "score": 0.976,
                "box": [
                    0,
                    480,
                    240,
                    720
                ]
            }
        ]
    },
    {
        "id": "normal1",
        "title": "Giao lộ bình thường · clip 1",
        "expected": "normal",
        "src": "/media/accident-normal1.mp4",
        "poster": "/media/accident-normal1.jpg",
        "duration": 30,
        "width": 1280,
        "height": 720,
        "fps": 30,
        "alarms": []
    },
    {
        "id": "normal3",
        "title": "Giao lộ bình thường · clip 3",
        "expected": "normal",
        "src": "/media/accident-normal3.mp4",
        "poster": "/media/accident-normal3.jpg",
        "duration": 30,
        "width": 1280,
        "height": 720,
        "fps": 30,
        "alarms": []
    },
    {
        "id": "normal4",
        "title": "Giao lộ bình thường · clip 4",
        "expected": "normal",
        "src": "/media/accident-normal4.mp4",
        "poster": "/media/accident-normal4.jpg",
        "duration": 30,
        "width": 1280,
        "height": 720,
        "fps": 30,
        "alarms": [
            {
                "t": 17.5,
                "firstHit": 14.5,
                "score": 0.957,
                "box": [
                    347,
                    240,
                    587,
                    480
                ]
            }
        ],
        "knownFalseAlarm": "Ca báo nhầm đã biết: ở giây 17,5 model báo tai nạn trên một đoạn mặt đường gần như trống, trong khi clip không có tai nạn. Trên hệ thống thật, cảnh báo này nằm ở trạng thái \"nghi vấn\" và người vận hành bấm \"Báo nhầm\" kèm lý do. Đây là 1 trong 6 clip bình thường bị báo nhầm ở đánh giá 13 clip."
    }
];
