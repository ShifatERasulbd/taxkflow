import unittest

import server


class FitTests(unittest.TestCase):
    def test_supported_aspect_ratio_stays_within_pixel_limit(self):
        width, height = server.fit(2048, 512)

        self.assertEqual((width % 8, height % 8), (0, 0))
        self.assertGreaterEqual(width, 256)
        self.assertGreaterEqual(height, 256)
        self.assertLessEqual(width * height, server.MAX_PIXELS)

    def test_rejects_aspect_ratio_over_four_to_one(self):
        with self.assertRaisesRegex(ValueError, '4:1'):
            server.fit(256, 2048)


if __name__ == "__main__":
    unittest.main()
